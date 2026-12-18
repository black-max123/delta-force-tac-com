# NHẬT KÝ SỬ DỤNG AI — DỰ ÁN WEBSITE DELTA FORCE TAC-COM

## 1. Thông tin chung dự án

- **Tên dự án:** Delta Force TAC-COM (Delta Force Service Hub)
- **Website triển khai:** `https://ngodinhvan.id.vn`
- **Nền tảng kỹ thuật:** WordPress (PHP 8.2/8.3+, MySQL/InnoDB, LiteSpeed Cache, Rank Math SEO, Hosting TENTEN)
- **Mục đích sử dụng:** Sản phẩm phục vụ mục đích học tập, nghiên cứu phát triển hệ thống web WordPress tùy biến, không mang tính thương mại.
- **Công cụ AI hỗ trợ:**
  - **Google Antigravity (AI Coding & Agentic Assistant):** Phân tích mã nguồn, lập trình PHP/JS/CSS, kiểm thử tự động, kiểm toán bản live qua trình duyệt và kết nối MCP Server.
  - **Google Stitch:** Thiết kế phong cách giao diện Tactical Gaming ban đầu (nền đen Carbon `#0b0e14`, xanh Neon `#9ee939`).
  - **Google Gemini API:** Tích hợp phía máy chủ vào Trợ lý bóng chat AI 24/7 (`delta-force-ai-assistant`) và công cụ biên tập/dịch tóm tắt bản tin tiếng Việt (`delta-force-core`).
- **Cấu trúc sản phẩm hiện hành:**

| Thành phần | Phiên bản | Vai trò chính |
| :--- | :---: | :--- |
| `delta-force-theme` | **v1.9.1** | Giao diện Tactical Gaming, Trình Chỉnh Sửa Giao Diện Trực Quan, Global Image Manager, 17 ảnh game thực tế chuẩn 16:9 WebP |
| `delta-force-core` | **v3.2.1** | Hệ thống đặt lịch chống trùng lịch (giữ lịch 5 phút), Hộ tống TIER-S/A/B, Auto Accept, Thanh toán độc lập `/thanh-toan/`, Bản tin SEO, Bảo mật, MCP Server |
| `delta-force-ai-assistant` | **v1.2.1** | Bóng chat Trợ lý AI 24/7 tích hợp Gemini API + chế độ FAQ dự phòng |

---

## 2. Nhật ký chi tiết theo từng giai đoạn phát triển

### Giai đoạn 1: Nâng cấp Đặt lịch, Kéo Lão Bản & Chuyển đổi "Tìm Đồ Đỏ" thành "Mua Đồ"
- **Mục tiêu yêu cầu AI:** Gỡ trường số lượng vật phẩm khỏi form đặt lịch Hộ tống, đồng bộ bảng màu trạng thái lịch (xanh lá/vàng/đỏ/xám/xanh dương) với cơ chế giữ lịch 5 phút; chuẩn hóa 3 gói Kéo Lão Bản (1vs1, 2vs1, 3 Tam Thái Tử); đổi tên toàn bộ "Tìm Đồ Đỏ" thành "Mua Đồ" (`/mua-do/`) với bộ lọc độ hiếm/giá/tồn kho và quản trị vật phẩm trong WP Admin.
- **Kết quả AI thực hiện:** Cập nhật CSDL, shortcode đặt lịch/dịch vụ, menu quản trị *Quản lý dịch vụ* & *Quản lý vật phẩm*, chuyển hướng URL cũ tránh lỗi 404.
- **Kiểm duyệt của người thực hiện:** Đối chiếu quy trình đặt đơn không qua giỏ hàng, kiểm tra dữ liệu thật (không dùng đánh giá hay số liệu khách hàng giả).

### Giai đoạn 2: Hệ thống Hộ tống nâng cao (Auto Accept, TIER-S/A/B, Logo mới & Phân quyền Header)
- **Mục tiêu yêu cầu AI:** Thêm nút **Tự động nhận đơn (Auto Accept)** trong Escort Dashboard kiểm tra lịch rảnh và chống trùng lịch; chuẩn hóa 3 cấp độ **TIER-S (Vàng kim), TIER-A (Tím), TIER-B (Xanh dương)**; thiết kế lại Logo khiên kết hợp chữ **DF** (SVG nền trong suốt); đồng bộ nút điều hướng trên Header theo đúng vai trò Khách hàng / Hộ tống / Admin.
- **Kết quả AI thực hiện:** Nâng cấp bộ máy phân công tự động ưu tiên Hộ tống khách chọn, bổ sung quản lý TIER & phụ phí, tạo `df-logo-shield.svg` & `df-favicon.svg`, phân quyền hiển thị Header.
- **Kiểm duyệt của người thực hiện:** Phát hiện bố cục Escort Dashboard bị co cột và chữ xuống dòng bất thường trên màn hình thực tế → yêu cầu sửa triệt để ở giai đoạn tiếp theo.

### Giai đoạn 3: Sửa lỗi giao diện Escort Dashboard, Kiểm toán toàn diện & Việt hóa 100%
- **Mục tiêu yêu cầu AI:** Biên dịch lại `stitch.css`, thiết kế lại lưới Escort Dashboard (Hàng 1 thông tin & Auto Accept, Hàng 2 gồm 6 thẻ thống kê, Hàng 3 chia 65% đơn hàng / 35% lịch làm việc); tinh gọn quy trình Kéo Lão Bản về 5 trạng thái (*Đơn mới, Chưa thực hiện, Đang thực hiện, Hoàn thành, Đã hủy*, bỏ phần trăm tiến độ và minh chứng); Việt hóa toàn bộ giao diện và xóa các nhãn tiếng Anh trang trí thừa.
- **Kết quả AI thực hiện:** Kiểm thử responsive tại 1440px, 1024px, 768px và 390px; rà soát mã nguồn Theme + 2 Plugin để Việt hóa thống nhất toàn bộ thông báo, trạng thái đơn, email và trang quản trị.
- **Kiểm duyệt của người thực hiện:** Kiểm tra quy tắc chỉ cộng thu nhập Hộ tống khi đơn chuyển **Hoàn thành** và chống cộng trùng thu nhập.

### Giai đoạn 4: Chức năng Đặt lại dữ liệu thử nghiệm (Reset Website) & Hệ thống Thanh toán riêng
- **Mục tiêu yêu cầu AI:** Bổ sung công cụ **Đặt lại dữ liệu** trong WP Admin với transaction InnoDB, tự sao lưu trước khi reset, yêu cầu nhập `RESET` và bảo vệ tuyệt đối tài khoản Admin, dịch vụ, hình ảnh, cấu hình API; hoàn thiện trang `/thanh-toan/` tính giá phía máy chủ, đồng hồ giữ lịch 5 phút, VietQR theo từng đơn, đối soát thủ công và webhook.
- **Kết quả AI thực hiện:** Xây dựng module Reset an toàn theo thứ tự khóa ngoại và hoàn thiện luồng thanh toán đồng bộ với hệ thống phân công Hộ tống.

### Giai đoạn 5: Thử nghiệm WooCommerce & Quyết định gỡ bỏ để vận hành độc lập
- **Mục tiêu yêu cầu AI:** Thử nghiệm tích hợp WooCommerce/HPOS làm lõi đơn hàng & thanh toán; sau khi đánh giá thực tế thấy nặng và phát sinh sự phụ thuộc thừa, yêu cầu **loại bỏ hoàn toàn WooCommerce**, khôi phục hệ thống thanh toán độc lập của `delta-force-core` tại `/thanh-toan/`.
- **Kết quả AI thực hiện:** Gỡ sạch hook/shortcode/CSS WooCommerce, đảm bảo website chạy độc lập, nhẹ và tương thích hoàn toàn với Hosting TENTEN mà không mất lịch sử đơn hàng.

### Giai đoạn 6: Hệ thống Bản Tin Delta Force chuẩn SEO (`/ban-tin/`)
- **Mục tiêu yêu cầu AI:** Thêm mục **Bản tin** vào thanh menu chính; xây dựng trang tin tức chuyên về game Delta Force có tìm kiếm, bộ lọc chuyên mục, bài nổi bật, phân trang; tích hợp **Gemini API** để tóm tắt, dịch tiếng Việt, chuẩn hóa H1–H3, Meta Description, Tags, Schema, ảnh bìa WebP và kiểm tra chống trùng lặp sự kiện; sau đó tinh gọn loại bỏ chức năng tự tìm Google Search Grounding để Admin chủ động nhập nguồn tin & duyệt biên tập.
- **Kết quả AI thực hiện:** Triển khai hệ thống Bản tin (`dfh_news`) đồng bộ Rank Math SEO, tạo và xuất bản **21 bản tin thực tế** về Delta Force bằng tiếng Việt có nguồn tham khảo và ảnh bìa tối ưu.

### Giai đoạn 7: Tối ưu hiệu suất PageSpeed Mobile (từ 74/100 hướng tới >90)
- **Mục tiêu yêu cầu AI:** Khắc phục các điểm nghẽn PageSpeed Mobile: ép `loading="eager"` + `fetchpriority="high"` + preload động cho ảnh Hero LCP (`dfh_hero_image`); loại bỏ tệp Google Fonts Material Symbols nặng **3.939 KiB** thay bằng SVG nội tuyến; tối ưu font tiếng Việt với `font-display: swap`; chỉ tải `dfh-calendar.js` tại các trang cần lịch; tương thích LiteSpeed Cache.
- **Kết quả AI thực hiện:** Giảm đáng kể dung lượng tải trang ban đầu, tối ưu ảnh WebP tự động và CSS Critical Above-the-Fold.

### Giai đoạn 8: Bảo mật, Sao lưu Google Drive & Kết nối MCP Server
- **Mục tiêu yêu cầu AI:** Hoàn thiện giới hạn đăng nhập sai tối đa **5 lần / khóa 30 phút**, bổ sung CAPTCHA đăng nhập, rà soát phân quyền Admin/Customer/Escort và bảo vệ API Key; gỡ cơ chế sao lưu cục bộ cũ để chuyển sang **UpdraftPlus → Google Drive** (DB hằng ngày, mã nguồn/ảnh hằng tuần, giữ 7 bản); xây dựng và kết nối **MCP Server (`delta-force-website`)** giúp AI kiểm tra trực tiếp trạng thái thực tế của `ngodinhvan.id.vn`.
- **Kết quả AI thực hiện:** Hoàn thiện endpoint JSON-RPC 2.0 bảo mật `/wp-json/dfh/v1/mcp` với đầy đủ công cụ đọc dữ liệu đơn hàng, dịch vụ, vật phẩm, hộ tống, bản tin và xóa cache LiteSpeed.

### Giai đoạn 9: Kiểm toán bản live `ngodinhvan.id.vn`, Sửa lệch thẻ Dịch vụ & Sửa lỗi Đặt lịch
- **Mục tiêu yêu cầu AI:** Kiểm tra trực tiếp bản live trên Desktop/Mobile; sửa lỗi lệch chiều cao và vị trí nút tại khu vực **5 thẻ Danh mục Dịch vụ**; thay 5 ảnh danh mục dịch vụ bằng ảnh thật của game Delta Force; xử lý sự cố **khách hàng không đặt lịch được**.
- **Kết quả AI thực hiện:**
  - Chuẩn hóa CSS Grid 5 cột đều chiều cao, tỷ lệ ảnh 16:9 và đẩy nút *Xem chi tiết* thẳng hàng đáy.
  - Tìm ra nguyên nhân gốc lỗi đặt lịch: **LiteSpeed Cache lưu cache REST API `/calendar/slots` tới 7 ngày** khiến trình duyệt nhận danh sách khung giờ rỗng cũ; bổ sung header `no-cache` + giao diện chọn ngày `T2–CN` cho Admin và xác minh bản live hiển thị đủ khung giờ xanh trống.

### Giai đoạn 10: Thử nghiệm & Gỡ bỏ gửi hóa đơn qua Email/OTP
- **Mục tiêu yêu cầu AI:** Ban đầu triển khai xác minh Email bằng mã OTP 6 số và gửi hóa đơn tự động qua `wp_mail()` / FluentSMTP (Gmail API); sau khi cấu hình thực tế thấy rườm rà và phát sinh lỗi gửi thư trên môi trường hosting, người thực hiện quyết định **loại bỏ hoàn toàn chức năng nhận biên lai qua Email và bước xác minh OTP trước khi thanh toán**.
- **Kết quả AI thực hiện:** Gỡ sạch `class-dfh-invoice-email.php`, toàn bộ hook và khung OTP/Email ở trang thanh toán, giúp luồng đặt dịch vụ nhanh gọn trở lại (`delta-force-core v3.2.1`).

### Giai đoạn 11: Trình Chỉnh Sửa Giao Diện Trực Quan & Thay Thế Hình Ảnh Trực Tiếp
- **Mục tiêu yêu cầu AI:** Nâng cấp **Appearance** thành **Trình Chỉnh Sửa Giao Diện Trực Quan** (`WP Admin → Giao diện → Chỉnh sửa giao diện` & nút trên Admin Bar) giúp Admin tự sửa nội dung, kiểu chữ, màu sắc, bố cục, menu, thông tin liên hệ trên đủ **12 trang** mà không cần sửa code hay vào GitHub; bổ sung tính năng di chuột vào bất kỳ ảnh hoặc ảnh nền CSS nào → hiện nút **`🖼 Thay hình ảnh`** với modal **so sánh Ảnh Cũ / Ảnh Mới**, cắt ảnh trực tiếp, chọn Media Library / tải từ máy tính và lưu thật vào CSDL.
- **Kết quả AI thực hiện:** Nâng cấp `DFT_Appearance` & `DFT_Image_Manager` (`delta-force-theme v1.9.0`) kèm lá chắn bảo vệ vùng nghiệp vụ (không cho ẩn/xóa form đặt lịch, thanh toán, đăng nhập), lưu 25 mốc lịch sử, hỗ trợ hoàn tác/làm lại, xuất nhập JSON và tự rollback nếu lỗi ghi DB.

### Giai đoạn 12: Kiểm kê & Thay thế toàn bộ 17/17 ảnh AI (Stitch) bằng ảnh game thực tế
- **Mục tiêu yêu cầu AI:** Rà soát toàn bộ ảnh còn lại do AI tạo trong thư mục `assets/images/stitch/` và thay thế 100% bằng ảnh thực tế của game Delta Force tìm từ Google và nguồn chính thức, đảm bảo mỗi ảnh khớp đúng nội dung hiển thị.
- **Kết quả AI thực hiện:** Tìm kiếm, xác minh trực quan và tối ưu hóa **17 ảnh thực tế riêng biệt (16:9 WebP + JPG/PNG)** cho: Hero Banner, Cổng Hộ Tống, 3 Operator (D-Wolf, Luna, Hackclaw), Kéo 2vs1 & 3 Tam Thái Tử, 4 bản đồ Safe Box (Zero Dam, Layali Grove, Brakkesh, Space City), 4 vật phẩm Mua Đồ in-game (Tim Châu Phi, Keycard, Vi Mạch Quân Sự, Lõi Năng Lượng) và 2 gói Nạp Game (`delta-force-theme v1.9.1`).

---

## 3. Bảng tóm tắt nhật ký tương tác (Mẫu dùng cho Báo cáo học tập)

| STT | Hạng mục công việc | Vai trò của AI | Vai trò kiểm chứng & quyết định của sinh viên / Admin |
| :-: | :--- | :--- | :--- |
| 1 | Kiến trúc Đặt lịch, Kéo Lão Bản & Mua Đồ | Thiết kế schema DB, viết code PHP/JS chống trùng lịch 5 phút & bộ lọc vật phẩm | Xác định nghiệp vụ thực tế, bỏ giỏ hàng, kiểm duyệt không dùng dữ liệu giả |
| 2 | Hộ tống Auto Accept, TIER-S/A/B & Dashboard | Xây dựng thuật toán phân công công bằng, biên dịch CSS responsive 4 kích thước màn hình | Phát hiện lỗi co cột trên trình duyệt thực tế và yêu cầu chỉnh lại lưới 65/35 |
| 3 | Việt hóa toàn hệ thống & Tinh gọn trạng thái đơn | Quét toàn bộ Theme/Plugin, ánh xạ mã trạng thái sang tiếng Việt, bỏ tiến độ % thừa | Duyệt thuật ngữ tiếng Việt tự nhiên, giữ nguyên thuật ngữ game cần thiết |
| 4 | Thanh toán độc lập & Đặt lại dữ liệu thử nghiệm | Thử nghiệm WooCommerce rồi gỡ bỏ theo yêu cầu; hoàn thiện `/thanh-toan/` & Reset InnoDB | Đưa ra quyết định kiến trúc bỏ WooCommerce & bỏ gửi hóa đơn Email/OTP để tối ưu trải nghiệm |
| 5 | Bản tin Delta Force SEO & Tối ưu PageSpeed | Tích hợp Gemini API biên tập tiếng Việt, xuất bản 21 bài, gỡ font 3.94 MB, tối ưu LCP Hero | Kiểm duyệt nội dung bài viết, kiểm soát API Key, yêu cầu bỏ tự tìm kiếm Google tự động |
| 6 | Bảo mật, UpdraftPlus, MCP Server & Gỡ lỗi live | Khóa đăng nhập 5 lần/30 phút, kết nối MCP, chẩn đoán lỗi cache REST LiteSpeed ở lịch đặt | Triển khai thực tế lên Hosting TENTEN (`ngodinhvan.id.vn`), kiểm thử đặt lịch & cấu hình sao lưu |
| 7 | Trình chỉnh sửa trực quan & Thay 17/17 ảnh game thật | Xây dựng Click-to-Edit Inspector 12 trang, Modal thay ảnh Cũ/Mới, tìm & tối ưu 17 ảnh từ Google | Kiểm tra tính dễ dùng cho Admin không cần code, yêu cầu thay toàn bộ ảnh AI bằng ảnh game thực tế |

---

## 4. Nguyên tắc kiểm soát và đảm bảo chất lượng khi sử dụng AI

1. **Con người giữ quyền quyết định kiến trúc:** Mọi thay đổi lớn (bỏ WooCommerce, bỏ gửi hóa đơn qua Email/OTP, tinh gọn quy trình đơn Hộ tống, thay ảnh AI bằng ảnh thực tế) đều xuất phát từ đánh giá và quyết định trực tiếp của chủ dự án.
2. **Kiểm thử và đối chiếu trên môi trường thực tế:** Mã nguồn do AI tạo đều được kiểm tra cú pháp tự động (`node --check`, kiểm tra cân bằng PHP/CSS, kiểm tra bảo mật `manage_options` & Nonce), đóng gói thành bản phát hành chuẩn trong `TENTEN_RELEASE` và đối chiếu trực tiếp trên `https://ngodinhvan.id.vn`.
3. **Bảo toàn dữ liệu & An toàn bảo mật:** Không sửa trực tiếp mã nguồn khi tùy chỉnh giao diện, không lưu lộ API Key phía trình duyệt, luôn sao lưu/giữ lịch sử khôi phục trước khi thay đổi cấu trúc hoặc dữ liệu.
4. **Minh bạch mục đích sử dụng:** Website hiển thị rõ tuyên bố miễn trừ trách nhiệm phục vụ mục đích học tập phi thương mại, chỉ sử dụng chế độ thanh toán thử nghiệm (Sandbox) trong quá trình phát triển và ghi nhận đầy đủ nguồn tham khảo cho các bản tin game.
