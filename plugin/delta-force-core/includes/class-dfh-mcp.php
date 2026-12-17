<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Máy chủ MCP (Model Context Protocol — Streamable HTTP JSON-RPC 2.0) tích hợp trực tiếp vào Delta Force Core.
 *
 * Endpoint: https://ngodinhvan.id.vn/wp-json/dfh/v1/mcp
 *
 * Bảo mật:
 * - Mặc định TẮT cho đến khi Admin chủ động bật tại WP Admin -> Delta Force Hub -> Bảo mật & Sao lưu -> Kết nối MCP Server.
 * - Xác thực bằng Bearer Token 64 ký tự (mã hóa OpenSSL AES-256-CBC trên máy chủ, kiểm tra bằng hash_equals) HOẶC WordPress Application Password quyền Admin (`manage_options`).
 * - Phân quyền 3 cấp độ do Admin kiểm soát: `readonly` (chỉ đọc), `content` (đọc + quản lý Bản tin/Vật phẩm/Cache), `full` (thêm thao tác mở khóa đăng nhập).
 * - TUYỆT ĐỐI không lộ API Key, mật khẩu, TOTP secret, không tự xác nhận thanh toán và không xóa đơn hàng/tài khoản.
 * - Giới hạn tần suất 60 yêu cầu/phút và ghi nhận đầy đủ vào Audit Log.
 */
final class DFH_MCP_Server
{
    public const OPTION_SETTINGS = 'dfh_mcp_settings';
    public const PROTOCOL_VERSION = '2025-03-26';
    public const RATE_LIMIT_PER_MIN = 60;

    public static function init(): void
    {
        add_action('rest_api_init', [self::class, 'register_route']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function default_settings(): array
    {
        return [
            'enabled' => false,
            'scope' => 'readonly', // 'readonly' | 'content' | 'full'
            'token_enc' => '',
            'token_hint' => '',
            'allow_wp_app_password' => true,
            'require_ssl' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function get_settings(): array
    {
        $saved = get_option(self::OPTION_SETTINGS, []);
        if (! is_array($saved)) {
            $saved = [];
        }

        return array_merge(self::default_settings(), $saved);
    }

    public static function endpoint_url(): string
    {
        return rest_url('dfh/v1/mcp');
    }

    /**
     * Tạo mới / xoay vòng Bearer Token 64 ký tự (chỉ hiển thị đúng 1 lần trong 120 giây cho Admin sao chép).
     */
    public static function rotate_token(int $admin_id): string
    {
        $plain = 'dfh_mcp_' . bin2hex(random_bytes(28));
        $cfg = self::get_settings();
        $cfg['token_enc'] = DFH_TOTP::encrypt_secret($plain);
        $cfg['token_hint'] = substr($plain, 0, 12) . '••••••' . substr($plain, -4);
        update_option(self::OPTION_SETTINGS, $cfg, false);

        if ($admin_id > 0) {
            set_transient('dfh_mcp_new_token_once_' . $admin_id, $plain, 120);
            if (class_exists('DFH_DB')) {
                DFH_DB::audit($admin_id, 'admin.mcp.token_rotated', 'mcp', null, 'Tạo mới mã bí mật kết nối MCP Server');
            }
        }

        return $plain;
    }

    /**
     * @param  array<string, mixed>  $post
     * @return array{ok: bool, message: string}
     */
    public static function save_settings_from_admin(array $post, int $admin_id): array
    {
        $cur = self::get_settings();
        $scope = sanitize_key((string) ($post['mcp_scope'] ?? 'readonly'));
        if (! in_array($scope, ['readonly', 'content', 'full'], true)) {
            $scope = 'readonly';
        }
        $enabled = ! empty($post['mcp_enabled']);

        $updated = [
            'enabled' => $enabled,
            'scope' => $scope,
            'token_enc' => (string) ($cur['token_enc'] ?? ''),
            'token_hint' => (string) ($cur['token_hint'] ?? ''),
            'allow_wp_app_password' => ! empty($post['mcp_allow_app_password']),
            'require_ssl' => ! empty($post['mcp_require_ssl']),
        ];
        update_option(self::OPTION_SETTINGS, $updated, false);

        // Nếu bật lần đầu mà chưa có token thì tự sinh luôn 1 token để Admin sao chép ngay
        $extra = '';
        if ($enabled && $updated['token_enc'] === '') {
            self::rotate_token($admin_id);
            $extra = ' Đã tự động tạo mã Bearer Token mới bên dưới — hãy sao chép ngay (chỉ hiển thị 1 lần).';
        }

        if ($admin_id > 0 && class_exists('DFH_DB')) {
            DFH_DB::audit($admin_id, 'admin.mcp.settings_saved', 'mcp', null, 'Cập nhật cấu hình MCP Server (Bật: ' . ($enabled ? 'Có' : 'Không') . ', Quyền: ' . $scope . ')');
        }

        return ['ok' => true, 'message' => 'Đã lưu cấu hình MCP Server thành công.' . $extra];
    }

    public static function register_route(): void
    {
        register_rest_route('dfh/v1', '/mcp', [
            'methods' => ['POST', 'GET'],
            'callback' => [self::class, 'handle_http_request'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * Xác thực yêu cầu MCP bằng Bearer Token mã hóa hoặc WordPress Admin Application Password.
     *
     * @return array{ok: bool, actor_id: int, auth_method: string, status: int, message: string}
     */
    private static function authenticate_request(WP_REST_Request $req, array $cfg): array
    {
        if (empty($cfg['enabled'])) {
            return ['ok' => false, 'actor_id' => 0, 'auth_method' => 'none', 'status' => 403, 'message' => 'MCP Server hiện đang tắt trong WP Admin -> Delta Force Hub -> Bảo mật & Sao lưu.'];
        }

        if (! empty($cfg['require_ssl']) && ! is_ssl()) {
            $host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
            if (! in_array($host, ['localhost', '127.0.0.1'], true)) {
                return ['ok' => false, 'actor_id' => 0, 'auth_method' => 'none', 'status' => 403, 'message' => 'Kết nối MCP bắt buộc sử dụng HTTPS.'];
            }
        }

        // Giới hạn tốc độ 60 req/phút theo IP
        $ip = class_exists('DFH_Security') ? DFH_Security::get_client_ip() : (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $rlKey = 'dfh_mcp_rl_' . substr(hash_hmac('sha256', $ip, wp_salt('auth')), 0, 16);
        $hits = (int) get_transient($rlKey);
        if ($hits >= self::RATE_LIMIT_PER_MIN) {
            return ['ok' => false, 'actor_id' => 0, 'auth_method' => 'rate_limit', 'status' => 429, 'message' => 'Quá giới hạn tần suất gọi MCP (60 yêu cầu/phút).'];
        }
        set_transient($rlKey, $hits + 1, 60);

        // 1. Kiểm tra Bearer Token / X-DFH-MCP-Token
        $authHeader = trim((string) $req->get_header('authorization'));
        $customHeader = trim((string) $req->get_header('x-dfh-mcp-token'));
        $providedToken = '';
        if ($customHeader !== '') {
            $providedToken = $customHeader;
        } elseif (stripos($authHeader, 'Bearer ') === 0) {
            $providedToken = trim(substr($authHeader, 7));
        }

        if ($providedToken !== '' && ! empty($cfg['token_enc'])) {
            $expected = DFH_TOTP::decrypt_secret((string) $cfg['token_enc']);
            if ($expected !== '' && hash_equals($expected, $providedToken)) {
                return ['ok' => true, 'actor_id' => 0, 'auth_method' => 'bearer_token', 'status' => 200, 'message' => 'OK'];
            }

            return ['ok' => false, 'actor_id' => 0, 'auth_method' => 'bearer_token', 'status' => 401, 'message' => 'Mã Bearer Token MCP không hợp lệ.'];
        }

        // 2. Fallback: WordPress Admin Application Password (Basic Auth được WP core xác thực sẵn)
        if (! empty($cfg['allow_wp_app_password']) && is_user_logged_in() && current_user_can('manage_options')) {
            return ['ok' => true, 'actor_id' => get_current_user_id(), 'auth_method' => 'wp_app_password', 'status' => 200, 'message' => 'OK'];
        }

        return ['ok' => false, 'actor_id' => 0, 'auth_method' => 'none', 'status' => 401, 'message' => 'Thiếu thông tin xác thực MCP (Bearer Token hoặc WordPress Admin Application Password).'];
    }

    public static function handle_http_request(WP_REST_Request $req): WP_REST_Response
    {
        $cfg = self::get_settings();
        $auth = self::authenticate_request($req, $cfg);
        if (! $auth['ok']) {
            return new WP_REST_Response([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => ['code' => -32001, 'message' => $auth['message']],
            ], $auth['status']);
        }

        if (strtoupper($req->get_method()) !== 'POST') {
            return new WP_REST_Response([
                'ok' => true,
                'name' => 'delta-force-tac-com-wp',
                'protocolVersion' => self::PROTOCOL_VERSION,
                'scope' => (string) $cfg['scope'],
                'message' => 'Endpoint MCP Streamable HTTP đang hoạt động. Gửi JSON-RPC 2.0 qua phương thức POST.',
            ], 200);
        }

        $body = $req->get_json_params();
        if (! is_array($body) || empty($body['method'])) {
            return new WP_REST_Response([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => ['code' => -32600, 'message' => 'Yêu cầu JSON-RPC 2.0 không hợp lệ.'],
            ], 400);
        }

        $id = $body['id'] ?? null;
        $method = (string) $body['method'];
        $params = is_array($body['params'] ?? null) ? $body['params'] : [];
        $scope = (string) ($cfg['scope'] ?? 'readonly');

        if ($method === 'notifications/initialized') {
            return new WP_REST_Response(null, 202);
        }

        if ($method === 'ping') {
            return self::rpc_ok($id, new stdClass());
        }

        if ($method === 'initialize') {
            return self::rpc_ok($id, [
                'protocolVersion' => self::PROTOCOL_VERSION,
                'capabilities' => [
                    'tools' => ['listChanged' => false],
                ],
                'serverInfo' => [
                    'name' => 'delta-force-tac-com-wp',
                    'version' => defined('DFH_VERSION') ? DFH_VERSION : '2.7.0',
                ],
                'instructions' => 'MCP Server trực tiếp của website WordPress Delta Force TAC-COM. Phạm vi quyền hiện tại: ' . $scope . '.',
            ]);
        }

        if ($method === 'tools/list') {
            return self::rpc_ok($id, ['tools' => self::allowed_tool_definitions($scope)]);
        }

        if ($method === 'tools/call') {
            $toolName = sanitize_key((string) ($params['name'] ?? ''));
            $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

            $res = self::dispatch_tool($toolName, $args, $scope, (int) $auth['actor_id']);

            return self::rpc_ok($id, [
                'content' => [[
                    'type' => 'text',
                    'text' => (string) wp_json_encode($res['data'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                ]],
                'isError' => ! empty($res['is_error']),
            ]);
        }

        return new WP_REST_Response([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => ['code' => -32601, 'message' => 'Không hỗ trợ phương thức MCP: ' . $method],
        ], 200);
    }

    private static function rpc_ok($id, $result): WP_REST_Response
    {
        return new WP_REST_Response([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ], 200);
    }

    private static function scope_rank(string $scope): int
    {
        return match ($scope) {
            'full' => 3,
            'content' => 2,
            default => 1,
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function allowed_tool_definitions(string $currentScope): array
    {
        $rank = self::scope_rank($currentScope);
        $all = [
            [
                'min_scope' => 'readonly',
                'name' => 'site_health_summary',
                'description' => 'Kiểm tra trạng thái sức khỏe website Delta Force TAC-COM: phiên bản WordPress/PHP, HTTPS, bảo mật đăng nhập/CAPTCHA, trạng thái sao lưu UpdraftPlus Google Drive và xung đột plugin.',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'min_scope' => 'readonly',
                'name' => 'list_news',
                'description' => 'Liệt kê hoặc tìm kiếm các Bản tin Delta Force (dfh_news) theo trạng thái (publish/draft/all), danh mục hoặc từ khóa.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['publish', 'draft', 'all'], 'description' => 'Trạng thái bài viết'],
                        'search' => ['type' => 'string', 'description' => 'Từ khóa tìm kiếm'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30, 'description' => 'Số bài tối đa (mặc định 10)'],
                    ],
                ],
            ],
            [
                'min_scope' => 'readonly',
                'name' => 'list_services_and_packages',
                'description' => 'Đọc danh sách dịch vụ (Kéo Lão Bản, Safe Box 3x3, Nạp Game) và bảng giá thực tế hiện hành từ cơ sở dữ liệu.',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'min_scope' => 'readonly',
                'name' => 'list_items',
                'description' => 'Đọc danh sách vật phẩm trang Mua Đồ (tên, độ hiếm, giá bán, tồn kho, trạng thái).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Lọc theo tên vật phẩm'],
                    ],
                ],
            ],
            [
                'min_scope' => 'readonly',
                'name' => 'list_recent_orders',
                'description' => 'Tra cứu tóm tắt các đơn hàng gần đây (mã đơn, dịch vụ, tổng tiền, trạng thái thanh toán & thực hiện — không xuất thông tin nhạy cảm).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30],
                        'payment_status' => ['type' => 'string', 'description' => 'Lọc theo trạng thái thanh toán (tùy chọn)'],
                    ],
                ],
            ],
            [
                'min_scope' => 'readonly',
                'name' => 'list_escorts',
                'description' => 'Xem danh sách Hộ tống, cấp độ TIER-S/A/B, trạng thái tự động nhận đơn và đánh giá.',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'min_scope' => 'readonly',
                'name' => 'list_active_login_locks',
                'description' => 'Xem danh sách IP/tài khoản hiện đang bị khóa đăng nhập 30 phút do nhập sai quá 5 lần.',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'min_scope' => 'readonly',
                'name' => 'news_auto_status',
                'description' => 'Xem trạng thái hệ thống AI tự động viết và đăng bài SEO (lịch 2 bài/ngày, số bài đã đăng hôm nay, trạng thái Gemini Key, WP-Cron kế tiếp và 10 nhật ký gần nhất — không lộ API Key).',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'min_scope' => 'content',
                'name' => 'create_or_update_news',
                'description' => 'Tạo mới (mặc định lưu Bản nháp draft) hoặc cập nhật Bản tin Delta Force kèm tiêu đề, mô tả, nội dung HTML, nguồn tham khảo và đồng bộ Rank Math SEO.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['title', 'content_html'],
                    'properties' => [
                        'post_id' => ['type' => 'integer', 'description' => 'ID bài viết nếu cập nhật (bỏ trống để tạo mới)'],
                        'title' => ['type' => 'string', 'description' => 'Tiêu đề bản tin'],
                        'slug' => ['type' => 'string', 'description' => 'Đường dẫn URL không dấu (tùy chọn)'],
                        'excerpt' => ['type' => 'string', 'description' => 'Mô tả ngắn'],
                        'content_html' => ['type' => 'string', 'description' => 'Nội dung HTML an toàn (dùng h2, h3, p, ul, li)'],
                        'status' => ['type' => 'string', 'enum' => ['draft', 'publish'], 'description' => 'Mặc định draft'],
                        'category_slug' => ['type' => 'string', 'description' => 'Slug chuyên mục (VD: tin-tuc-cap-nhat, ban-va, su-kien, huong-dan)'],
                        'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'source_name' => ['type' => 'string'],
                        'source_url' => ['type' => 'string'],
                        'focus_keyword' => ['type' => 'string'],
                        'secondary_keywords' => ['type' => 'string'],
                        'cover_image_url' => ['type' => 'string', 'description' => 'URL ảnh chính thức HTTPS để tải và nén WebP làm ảnh đại diện'],
                        'cover_alt' => ['type' => 'string', 'description' => 'Văn bản ALT mô tả ảnh đại diện'],
                        'schema_type' => ['type' => 'string', 'enum' => ['NewsArticle', 'Article', 'HowTo']],
                        'seo_title' => ['type' => 'string'],
                        'seo_desc' => ['type' => 'string'],
                    ],
                ],
            ],
            [
                'min_scope' => 'content',
                'name' => 'update_item_stock_or_price',
                'description' => 'Cập nhật giá bán, số lượng tồn kho hoặc trạng thái hiển thị của 1 vật phẩm trong danh mục Mua Đồ.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['item_id'],
                    'properties' => [
                        'item_id' => ['type' => 'integer'],
                        'price_vnd' => ['type' => 'integer', 'minimum' => 0],
                        'stock_qty' => ['type' => 'integer', 'minimum' => 0],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                'min_scope' => 'content',
                'name' => 'run_auto_news_publish',
                'description' => 'Chạy ngay 1 lượt AI tự tìm tin Delta Force, gom cụm sự kiện, kiểm tra chống trùng lặp 5 tầng và tự đăng Published (hoặc bỏ qua nếu không có tin mới đủ khác biệt).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'scan_only' => ['type' => 'boolean', 'description' => 'Nếu true chỉ quét và kiểm tra chống trùng lặp, không đăng bài'],
                    ],
                ],
            ],
            [
                'min_scope' => 'content',
                'name' => 'refresh_news_covers_from_official',
                'description' => 'Tự động tải ảnh báo chí chính thức Delta Force (Steam Store & Steam Announcements), chuyển sang WebP và gắn ALT duy nhất không trùng lặp cho các bản tin chưa có ảnh đại diện thật.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'force_all' => ['type' => 'boolean', 'description' => 'Mặc định false (chỉ cập nhật bài chưa có ảnh thật)'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                ],
            ],
            [
                'min_scope' => 'content',
                'name' => 'update_service_image',
                'description' => 'Tải ảnh 16:9 vào Thư viện Media WordPress ở định dạng WebP và cập nhật đồng bộ cho 1 trong 5 danh mục dịch vụ trên Trang chủ (keo-lao-ban, safe-box-3x3, mua-do, nap-game, ho-tro).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['service_slug'],
                    'properties' => [
                        'service_slug' => ['type' => 'string', 'enum' => ['keo-lao-ban', 'safe-box-3x3', 'mua-do', 'nap-game', 'ho-tro']],
                        'image_url' => ['type' => 'string', 'description' => 'URL HTTPS của ảnh nguồn (để trống nếu dùng ảnh WebP đi kèm plugin)'],
                        'image_base64' => ['type' => 'string', 'description' => 'Chuỗi base64 của ảnh (tùy chọn)'],
                        'alt_text' => ['type' => 'string', 'description' => 'Văn bản ALT tiếng Việt mô tả hình ảnh'],
                    ],
                ],
            ],
            [
                'min_scope' => 'content',
                'name' => 'purge_site_cache',
                'description' => 'Gửi lệnh làm mới bộ nhớ đệm LiteSpeed Cache và Rank Math XML Sitemap.',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'min_scope' => 'full',
                'name' => 'unlock_login_lock',
                'description' => 'Mở khóa 1 bản ghi khóa đăng nhập 30 phút bằng lock_id lấy từ list_active_login_locks.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['lock_id'],
                    'properties' => [
                        'lock_id' => ['type' => 'string'],
                    ],
                ],
            ],
        ];

        $out = [];
        foreach ($all as $t) {
            if ($rank >= self::scope_rank((string) $t['min_scope'])) {
                unset($t['min_scope']);
                $out[] = $t;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{is_error: bool, data: mixed}
     */
    private static function dispatch_tool(string $tool, array $args, string $scope, int $actorId): array
    {
        global $wpdb;
        $rank = self::scope_rank($scope);

        if (class_exists('DFH_DB')) {
            DFH_DB::audit($actorId > 0 ? $actorId : null, 'mcp.tool_call', 'mcp', null, 'MCP gọi công cụ: ' . $tool . ' (scope: ' . $scope . ')');
        }

        if ($tool === 'site_health_summary') {
            return [
                'is_error' => false,
                'data' => [
                    'site_url' => home_url('/'),
                    'dfh_version' => defined('DFH_VERSION') ? DFH_VERSION : '',
                    'dft_version' => defined('DFT_VERSION') ? DFT_VERSION : '',
                    'security' => class_exists('DFH_Security') ? DFH_Security::get_security_audit_summary() : [],
                    'updraftplus' => class_exists('DFH_Updraft_Bridge') ? DFH_Updraft_Bridge::get_updraft_status() : [],
                    'backup_conflicts' => class_exists('DFH_Updraft_Bridge') ? DFH_Updraft_Bridge::detect_conflicting_backup_plugins() : [],
                    'news_auto_publisher' => class_exists('DFH_News_Auto_Publisher') ? DFH_News_Auto_Publisher::get_status_summary() : [],
                ],
            ];
        }

        if ($tool === 'news_auto_status') {
            return [
                'is_error' => false,
                'data' => class_exists('DFH_News_Auto_Publisher') ? DFH_News_Auto_Publisher::get_status_summary() : ['enabled' => false],
            ];
        }

        if ($tool === 'run_auto_news_publish') {
            if ($rank < 2) {
                return ['is_error' => true, 'data' => ['error' => 'Cần phạm vi quyền MCP từ content trở lên để chạy tự động đăng bản tin.']];
            }
            if (! class_exists('DFH_News_Auto_Publisher')) {
                return ['is_error' => true, 'data' => ['error' => 'Module DFH_News_Auto_Publisher chưa được kích hoạt.']];
            }
            if (! empty($args['scan_only'])) {
                $raw = DFH_News_Auto_Publisher::discover_verified_news(DFH_News_Auto_Publisher::get_settings());
                $clusters = DFH_News_Auto_Publisher::cluster_news_by_event($raw);
                $history = DFH_News_Auto_Publisher::build_history_index();
                $summary = [];
                foreach (array_slice($clusters, 0, 10) as $cl) {
                    $ev = DFH_News_Auto_Publisher::evaluate_cluster_uniqueness($cl, $history);
                    $summary[] = [
                        'title' => (string) ($cl['primary_title'] ?? ''),
                        'sources_count' => count((array) ($cl['sources'] ?? [])),
                        'allowed' => (bool) $ev['allowed'],
                        'reason' => (string) $ev['reason'],
                    ];
                }

                return ['is_error' => false, 'data' => ['raw_sources' => count($raw), 'event_clusters' => count($clusters), 'clusters' => $summary]];
            }
            $res = DFH_News_Auto_Publisher::publish_one_auto_article(true, 'mcp_manual_run', $actorId);

            return ['is_error' => ! $res['ok'], 'data' => $res];
        }

        if ($tool === 'refresh_news_covers_from_official') {
            if ($rank < 2) {
                return ['is_error' => true, 'data' => ['error' => 'Cần phạm vi quyền MCP từ content trở lên.']];
            }
            if (! class_exists('DFH_News_Auto_Publisher')) {
                return ['is_error' => true, 'data' => ['error' => 'Module DFH_News_Auto_Publisher chưa sẵn sàng.']];
            }
            $forceAll = ! empty($args['force_all']);
            $limit = max(1, min(50, (int) ($args['limit'] ?? 30)));
            $res = DFH_News_Auto_Publisher::refresh_missing_covers_from_official($forceAll, $limit);

            return ['is_error' => ! $res['ok'], 'data' => $res];
        }

        if ($tool === 'list_news') {
            $st = sanitize_key((string) ($args['status'] ?? 'all'));
            $limit = max(1, min(30, (int) ($args['limit'] ?? 10)));
            $qArgs = [
                'post_type' => DFH_News::CPT,
                'post_status' => $st === 'all' ? ['publish', 'draft', 'future', 'private'] : [$st],
                'posts_per_page' => $limit,
                'orderby' => 'date',
                'order' => 'DESC',
            ];
            if (! empty($args['search'])) {
                $qArgs['s'] = sanitize_text_field((string) $args['search']);
            }
            $rows = [];
            foreach (get_posts($qArgs) as $p) {
                $pid = (int) $p->ID;
                $rows[] = [
                    'id' => $pid,
                    'title' => get_the_title($pid),
                    'status' => $p->post_status,
                    'slug' => $p->post_name,
                    'url' => $p->post_status === 'publish' ? get_permalink($pid) : get_preview_post_link($pid),
                    'date' => $p->post_date,
                    'views' => DFH_News::get_views($pid),
                    'source_name' => (string) get_post_meta($pid, '_dfh_news_source_name', true),
                    'source_url' => (string) get_post_meta($pid, '_dfh_news_source_url', true),
                ];
            }

            return ['is_error' => false, 'data' => ['count' => count($rows), 'items' => $rows]];
        }

        if ($tool === 'list_services_and_packages') {
            $services = $wpdb->get_results('SELECT id, slug, name, service_type, image_url, is_active FROM ' . DFH_DB::table('services') . ' ORDER BY sort_order ASC, id ASC', ARRAY_A) ?: [];
            $packages = $wpdb->get_results('SELECT id, service_id, code, name, base_price_vnd, vip_surcharge_vnd, required_escorts, min_hours, max_hours, is_active FROM ' . DFH_DB::table('packages') . ' ORDER BY sort_order ASC, id ASC', ARRAY_A) ?: [];

            return ['is_error' => false, 'data' => ['services' => $services, 'packages' => $packages]];
        }

        if ($tool === 'list_items') {
            $tbl = DFH_DB::table('items');
            $search = trim(sanitize_text_field((string) ($args['search'] ?? '')));
            if ($search !== '') {
                $like = '%' . $wpdb->esc_like($search) . '%';
                $items = $wpdb->get_results($wpdb->prepare("SELECT id, code, name, rarity, price_vnd, stock_qty, is_active, is_out_of_stock FROM {$tbl} WHERE is_archived = 0 AND name LIKE %s ORDER BY sort_order ASC, id ASC LIMIT 50", $like), ARRAY_A) ?: [];
            } else {
                $items = $wpdb->get_results("SELECT id, code, name, rarity, price_vnd, stock_qty, is_active, is_out_of_stock FROM {$tbl} WHERE is_archived = 0 ORDER BY sort_order ASC, id ASC LIMIT 50", ARRAY_A) ?: [];
            }

            return ['is_error' => false, 'data' => ['count' => count($items), 'items' => $items]];
        }

        if ($tool === 'list_recent_orders') {
            $limit = max(1, min(30, (int) ($args['limit'] ?? 15)));
            $tbl = DFH_DB::table('orders');
            $paySt = sanitize_key((string) ($args['payment_status'] ?? ''));
            if ($paySt !== '') {
                $orders = $wpdb->get_results($wpdb->prepare("SELECT id, order_code, service_id, package_id, total_vnd, payment_status, service_status, scheduled_date, duration_hours, created_at FROM {$tbl} WHERE payment_status = %s ORDER BY id DESC LIMIT %d", $paySt, $limit), ARRAY_A) ?: [];
            } else {
                $orders = $wpdb->get_results($wpdb->prepare("SELECT id, order_code, service_id, package_id, total_vnd, payment_status, service_status, scheduled_date, duration_hours, created_at FROM {$tbl} ORDER BY id DESC LIMIT %d", $limit), ARRAY_A) ?: [];
            }

            return ['is_error' => false, 'data' => ['count' => count($orders), 'orders' => $orders]];
        }

        if ($tool === 'list_escorts') {
            $tbl = DFH_DB::table('escort_profiles');
            $rows = $wpdb->get_results(
                "SELECT e.user_id, e.callsign, u.display_name, e.tier, e.is_accepting_orders, e.rating_avg, e.completed_missions
                 FROM {$tbl} e
                 LEFT JOIN {$wpdb->users} u ON u.ID = e.user_id
                 ORDER BY e.tier ASC, e.completed_missions DESC
                 LIMIT 50",
                ARRAY_A
            ) ?: [];

            return ['is_error' => false, 'data' => ['count' => count($rows), 'escorts' => $rows]];
        }

        if ($tool === 'list_active_login_locks') {
            $locks = class_exists('DFH_Security') ? DFH_Security::get_active_locks() : [];

            return ['is_error' => false, 'data' => ['count' => count($locks), 'locks' => $locks]];
        }

        if ($tool === 'create_or_update_news') {
            if ($rank < 2) {
                return ['is_error' => true, 'data' => ['error' => 'Cần cấp quyền MCP từ mức "content" trở lên để tạo/sửa Bản tin.']];
            }
            $postId = max(0, (int) ($args['post_id'] ?? 0));
            $title = trim(sanitize_text_field((string) ($args['title'] ?? '')));
            $content = wp_kses_post((string) ($args['content_html'] ?? ''));
            $excerpt = sanitize_textarea_field((string) ($args['excerpt'] ?? ''));
            $status = sanitize_key((string) ($args['status'] ?? 'draft'));
            if (! in_array($status, ['draft', 'publish'], true)) {
                $status = 'draft';
            }
            if ($title === '' || $content === '') {
                return ['is_error' => true, 'data' => ['error' => 'Thiếu title hoặc content_html.']];
            }
            $postData = [
                'post_type' => DFH_News::CPT,
                'post_title' => $title,
                'post_excerpt' => $excerpt,
                'post_content' => $content,
                'post_status' => $status,
            ];
            $rawSlug = trim((string) ($args['slug'] ?? ''));
            if ($rawSlug !== '') {
                $postData['post_name'] = class_exists('DFH_News_SEO') ? DFH_News_SEO::vietnamese_slug($rawSlug, 10) : sanitize_title($rawSlug);
            } elseif ($postId === 0 && class_exists('DFH_News_SEO')) {
                $postData['post_name'] = DFH_News_SEO::vietnamese_slug($title, 10);
            }
            if ($postId > 0) {
                $postData['ID'] = $postId;
                $saved = wp_update_post($postData, true);
            } else {
                $postData['post_author'] = $actorId > 0 ? $actorId : 1;
                $saved = wp_insert_post($postData, true);
            }
            if (is_wp_error($saved)) {
                return ['is_error' => true, 'data' => ['error' => $saved->get_error_message()]];
            }
            $savedId = (int) $saved;

            $catSlug = sanitize_title((string) ($args['category_slug'] ?? ''));
            if ($catSlug !== '') {
                $term = get_term_by('slug', $catSlug, DFH_News::TAX_CAT);
                if ($term && ! is_wp_error($term)) {
                    wp_set_post_terms($savedId, [(int) $term->term_id], DFH_News::TAX_CAT, false);
                }
            }
            if (! empty($args['tags']) && is_array($args['tags'])) {
                wp_set_post_terms($savedId, array_map('sanitize_text_field', $args['tags']), DFH_News::TAX_TAG, false);
            }
            if (! empty($args['source_name'])) {
                update_post_meta($savedId, '_dfh_news_source_name', sanitize_text_field((string) $args['source_name']));
            }
            if (! empty($args['source_url'])) {
                update_post_meta($savedId, '_dfh_news_source_url', esc_url_raw((string) $args['source_url']));
            }
            $focusKw = sanitize_text_field((string) ($args['focus_keyword'] ?? ''));
            $secKw = sanitize_text_field((string) ($args['secondary_keywords'] ?? ''));
            $coverAlt = sanitize_text_field((string) ($args['cover_alt'] ?? $title));
            $schemaType = sanitize_text_field((string) ($args['schema_type'] ?? 'NewsArticle'));
            if (! in_array($schemaType, ['NewsArticle', 'Article', 'HowTo'], true)) {
                $schemaType = 'NewsArticle';
            }
            if ($focusKw !== '') {
                update_post_meta($savedId, '_dfh_news_focus_keyword', $focusKw);
            }
            if ($secKw !== '') {
                update_post_meta($savedId, '_dfh_news_secondary_keywords', $secKw);
            }
            update_post_meta($savedId, '_dfh_news_cover_alt', $coverAlt);
            update_post_meta($savedId, '_dfh_news_schema_type', $schemaType);

            $coverImgUrl = esc_url_raw(trim((string) ($args['cover_image_url'] ?? '')));
            $attachedImgId = (int) get_post_thumbnail_id($savedId);
            if ($coverImgUrl !== '' && class_exists('DFH_News_Auto_Publisher')) {
                $used = DFH_News_Auto_Publisher::collect_used_cover_source_urls();
                $attachedImgId = DFH_News_Auto_Publisher::assign_unique_official_cover_webp($savedId, $title, $coverAlt, [$coverImgUrl], $used);
            } elseif ($attachedImgId <= 0 && class_exists('DFH_News_Auto_Publisher')) {
                $used = DFH_News_Auto_Publisher::collect_used_cover_source_urls();
                $attachedImgId = DFH_News_Auto_Publisher::assign_unique_official_cover_webp($savedId, $title, $coverAlt, [], $used);
            }

            $seoTitle = sanitize_text_field((string) ($args['seo_title'] ?? $title));
            $seoDesc = sanitize_textarea_field((string) ($args['seo_desc'] ?? $excerpt));
            $seoKw = $focusKw !== ''
                ? trim($focusKw . ($secKw !== '' ? ', ' . $secKw : ''), ', ')
                : (! empty($args['tags']) && is_array($args['tags']) ? implode(', ', array_map('sanitize_text_field', $args['tags'])) : 'Delta Force');
            update_post_meta($savedId, '_dfh_news_seo_title', $seoTitle);
            update_post_meta($savedId, '_dfh_news_seo_desc', $seoDesc);
            update_post_meta($savedId, '_dfh_news_seo_keywords', $seoKw);
            if (method_exists('DFH_News', 'sync_rank_math_meta')) {
                DFH_News::sync_rank_math_meta($savedId, $seoTitle, $seoDesc, $seoKw);
            }
            $seoScore = 0;
            if (class_exists('DFH_News_SEO')) {
                $audit = DFH_News_SEO::analyze_post($savedId);
                $seoScore = (int) ($audit['score'] ?? 0);
                update_post_meta($savedId, '_dfh_news_seo_score', $seoScore);
            }
            if ($status === 'publish' && class_exists('DFH_News_AI_Editor')) {
                DFH_News_AI_Editor::purge_cache_for_news([$savedId]);
            }

            return [
                'is_error' => false,
                'data' => [
                    'post_id' => $savedId,
                    'status' => $status,
                    'seo_score' => $seoScore,
                    'cover_attachment_id' => $attachedImgId,
                    'cover_url' => DFH_News::get_cover_url($savedId, 'large'),
                    'preview_or_url' => $status === 'publish' ? get_permalink($savedId) : get_preview_post_link($savedId),
                    'admin_edit_url' => admin_url('admin.php?page=dfh-news&edit_news=' . $savedId),
                ],
            ];
        }

        if ($tool === 'update_item_stock_or_price') {
            if ($rank < 2) {
                return ['is_error' => true, 'data' => ['error' => 'Cần cấp quyền MCP từ mức "content" trở lên.']];
            }
            $itemId = max(0, (int) ($args['item_id'] ?? 0));
            if ($itemId <= 0) {
                return ['is_error' => true, 'data' => ['error' => 'item_id không hợp lệ.']];
            }
            $upd = [];
            if (isset($args['price_vnd'])) {
                $upd['price_vnd'] = max(0, (int) $args['price_vnd']);
            }
            if (isset($args['stock_qty'])) {
                $upd['stock_qty'] = max(0, (int) $args['stock_qty']);
            }
            if (isset($args['is_active'])) {
                $upd['is_active'] = ! empty($args['is_active']) ? 1 : 0;
            }
            if (empty($upd)) {
                return ['is_error' => true, 'data' => ['error' => 'Không có trường nào để cập nhật.']];
            }
            $wpdb->update(DFH_DB::table('items'), $upd, ['id' => $itemId]);

            return ['is_error' => false, 'data' => ['ok' => true, 'item_id' => $itemId, 'updated' => $upd]];
        }

        if ($tool === 'update_service_image') {
            if ($rank < 2) {
                return ['is_error' => true, 'data' => ['error' => 'Cần cấp quyền MCP từ mức "content" trở lên.']];
            }
            if (! class_exists('DFH_Service_Media')) {
                return ['is_error' => true, 'data' => ['error' => 'Module DFH_Service_Media chưa sẵn sàng.']];
            }
            $res = DFH_Service_Media::update_from_source(
                (string) ($args['service_slug'] ?? ''),
                (string) ($args['image_url'] ?? ''),
                (string) ($args['image_base64'] ?? ''),
                (string) ($args['alt_text'] ?? ''),
                $actorId
            );

            return ['is_error' => empty($res['ok']), 'data' => $res];
        }

        if ($tool === 'purge_site_cache') {
            if ($rank < 2) {
                return ['is_error' => true, 'data' => ['error' => 'Cần cấp quyền MCP từ mức "content" trở lên.']];
            }
            $purged = class_exists('DFH_News_AI_Editor') ? DFH_News_AI_Editor::purge_cache_for_news() : false;

            return ['is_error' => false, 'data' => ['ok' => true, 'litespeed_triggered' => $purged]];
        }

        if ($tool === 'unlock_login_lock') {
            if ($rank < 3) {
                return ['is_error' => true, 'data' => ['error' => 'Cần cấp quyền MCP mức "full" để mở khóa đăng nhập.']];
            }
            $lockId = sanitize_key((string) ($args['lock_id'] ?? ''));
            $ok = class_exists('DFH_Security') && DFH_Security::unlock_by_id($lockId, $actorId);

            return ['is_error' => ! $ok, 'data' => ['ok' => $ok, 'lock_id' => $lockId]];
        }

        return ['is_error' => true, 'data' => ['error' => 'Công cụ MCP không tồn tại: ' . $tool]];
    }

    /**
     * Giao diện Tab "🔌 Kết Nối MCP Server" trong WP Admin -> Delta Force Hub -> Bảo mật & Sao lưu.
     */
    public static function render_admin_mcp_tab(): void
    {
        $cfg = self::get_settings();
        $uid = get_current_user_id();
        $newTokenOnce = get_transient('dfh_mcp_new_token_once_' . $uid);
        if ($newTokenOnce) {
            delete_transient('dfh_mcp_new_token_once_' . $uid);
        }
        $endpoint = self::endpoint_url();
        $tools = self::allowed_tool_definitions((string) ($cfg['scope'] ?? 'readonly'));

        echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid ' . (! empty($cfg['enabled']) ? '#15803d' : '#64748b') . ';padding:16px;margin:12px 0;max-width:1100px;">';
        echo '<h2 style="margin-top:0;">Kết Nối MCP Server Trực Tiếp Với Website (Không Cần Jetpack)</h2>';
        echo '<p style="margin:0 0 8px;color:#334155;">Endpoint Streamable HTTP JSON-RPC 2.0: <code>' . esc_html($endpoint) . '</code> · Trạng thái: <strong>' . (! empty($cfg['enabled']) ? '<span style="color:#15803d;">● ĐANG BẬT</span>' : '<span style="color:#64748b;">○ ĐANG TẮT</span>') . '</strong> · Số công cụ đang mở: <strong>' . count($tools) . '</strong></p>';
        echo '</div>';

        if (is_string($newTokenOnce) && $newTokenOnce !== '') {
            echo '<div style="background:#f0fdf4;border:2px solid #16a34a;padding:16px;margin:14px 0;max-width:1100px;">';
            echo '<strong style="color:#15803d;">🔑 MÃ BEARER TOKEN MCP MỚI (CHỈ HIỂN THỊ ĐÚNG 1 LẦN — HÃY SAO CHÉP NGAY):</strong>';
            echo '<input type="text" readonly value="' . esc_attr($newTokenOnce) . '" onclick="this.select();" style="width:100%;font-family:monospace;font-size:13px;background:#fff;color:#0f172a;border:1px solid #16a34a;padding:8px;margin-top:8px;">';
            echo '<p style="margin:6px 0 0;font-size:12px;color:#166534;">Dán mã này vào biến môi trường <code>DFH_MCP_TOKEN</code> trong tệp <code>mcp_config.json</code> của Antigravity. Sau khi tải lại trang, mã gốc sẽ không thể xem lại.</p>';
            echo '</div>';
        }

        echo '<form method="POST" style="background:#fff;border:1px solid #dcdcde;padding:20px;margin:14px 0;max-width:1100px;">';
        wp_nonce_field('dfh_sec_backup_save_mcp_settings', '_dfh_sb_nonce');
        echo '<input type="hidden" name="dfh_sec_backup_action" value="save_mcp_settings">';
        echo '<table class="form-table">';
        echo '<tr><th>Kích hoạt MCP Server</th><td><label><input type="checkbox" name="mcp_enabled" value="1" ' . checked(! empty($cfg['enabled']), true, false) . '> <strong>Bật kết nối MCP Server tại <code>/wp-json/dfh/v1/mcp</code></strong></label></td></tr>';
        echo '<tr><th>Phạm vi quyền truy cập</th><td><select name="mcp_scope" style="min-width:340px;">';
        echo '<option value="readonly" ' . selected((string) $cfg['scope'], 'readonly', false) . '>Chỉ đọc (readonly) — Xem thống kê, bản tin, dịch vụ, vật phẩm, đơn hàng, hộ tống, khóa đăng nhập</option>';
        echo '<option value="content" ' . selected((string) $cfg['scope'], 'content', false) . '>Nội dung &amp; Danh mục (content) — Đọc + Tạo/sửa Bản tin, cập nhật giá/tồn kho Mua Đồ, xóa Cache</option>';
        echo '<option value="full" ' . selected((string) $cfg['scope'], 'full', false) . '>Quản trị mở rộng (full) — Gồm quyền content + Mở khóa IP đăng nhập 30 phút (vẫn cấm xóa đơn/tài khoản)</option>';
        echo '</select></td></tr>';
        echo '<tr><th>Bảo mật kết nối</th><td>';
        echo '<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="mcp_require_ssl" value="1" ' . checked(! empty($cfg['require_ssl']), true, false) . '> Bắt buộc kết nối qua HTTPS</label>';
        echo '<label style="display:block;"><input type="checkbox" name="mcp_allow_app_password" value="1" ' . checked(! empty($cfg['allow_wp_app_password']), true, false) . '> Cho phép xác thực bổ sung bằng WordPress Admin Application Password</label>';
        echo '<p class="description">Mã Bearer Token hiện tại: <code>' . esc_html((string) ($cfg['token_hint'] ?: 'Chưa tạo')) . '</code> (mã hóa AES-256-CBC ở máy chủ, giới hạn 60 yêu cầu/phút, ghi đầy đủ Audit Log).</p>';
        echo '</td></tr>';
        echo '</table>';
        echo '<p class="submit"><button type="submit" class="button button-primary button-large">Lưu Cấu Hình MCP Server</button></p>';
        echo '</form>';

        echo '<form method="POST" style="margin:0 0 18px;" onsubmit="return confirm(\'Tạo lại Bearer Token mới? Mọi kết nối MCP dùng token cũ sẽ bị ngắt ngay lập tức.\');">';
        wp_nonce_field('dfh_sec_backup_rotate_mcp_token', '_dfh_sb_nonce');
        echo '<input type="hidden" name="dfh_sec_backup_action" value="rotate_mcp_token">';
        echo '<button type="submit" class="button">🔑 Tạo Mới / Xoay Vòng Bearer Token MCP</button>';
        echo '</form>';

        // Danh sách công cụ đang mở theo scope
        echo '<h3>Các công cụ MCP đang khả dụng (' . count($tools) . ')</h3>';
        echo '<table class="widefat striped" style="max-width:1100px;"><thead><tr><th>Tên Công Cụ</th><th>Mô Tả</th></tr></thead><tbody>';
        foreach ($tools as $t) {
            echo '<tr><td><code>' . esc_html((string) $t['name']) . '</code></td><td>' . esc_html((string) $t['description']) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
}
