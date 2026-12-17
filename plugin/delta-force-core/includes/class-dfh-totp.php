<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Pure PHP RFC 6238 TOTP (SHA-1, 6 digits, 30s period) + OpenSSL AES-256-CBC secret encryption.
 * Zero Composer dependencies — 100% TENTEN Shared Hosting compatible.
 */
class DFH_TOTP
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generate_secret(int $length = 32): string
    {
        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::ALPHABET[random_int(0, 31)];
        }

        return $secret;
    }

    public static function generate_code(string $secret, ?int $timestamp = null): string
    {
        $timestamp = $timestamp ?? time();
        $counter = (int) floor($timestamp / 30);
        $key = self::base32_decode($secret);
        $binCounter = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac('sha1', $binCounter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $code = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($code % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function verify(string $secret, string $inputCode, int $user_id): bool
    {
        $clean = preg_replace('/\D/', '', $inputCode);
        if (strlen($clean) !== 6) {
            return false;
        }

        $now = time();
        $lastStep = (int) get_user_meta($user_id, 'dfh_2fa_last_step', true);

        for ($window = -1; $window <= 1; $window++) {
            $step = (int) floor(($now + ($window * 30)) / 30);
            if ($step <= $lastStep) {
                continue;
            }
            $expected = self::generate_code($secret, $step * 30);
            if (hash_equals($expected, $clean)) {
                update_user_meta($user_id, 'dfh_2fa_last_step', $step);

                return true;
            }
        }

        return false;
    }

    public static function encrypt_secret(string $plain): string
    {
        $key = hash('sha256', wp_salt('auth'), true);
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);

        return base64_encode($iv . $cipher);
    }

    public static function decrypt_secret(string $encoded): string
    {
        $raw = base64_decode($encoded, true);
        if (! is_string($raw) || strlen($raw) < 17) {
            return '';
        }
        $key = hash('sha256', wp_salt('auth'), true);
        $iv = substr($raw, 0, 16);
        $cipher = substr($raw, 16);
        $plain = openssl_decrypt($cipher, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);

        return is_string($plain) ? $plain : '';
    }

    /**
     * @return array{plain: list<string>, hashed: list<string>}
     */
    public static function generate_recovery_codes(int $count = 8): array
    {
        $plain = [];
        $hashed = [];
        for ($i = 0; $i < $count; $i++) {
            $code = strtoupper(bin2hex(random_bytes(3)) . '-' . bin2hex(random_bytes(3)));
            $plain[] = $code;
            $hashed[] = wp_hash_password($code);
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    public static function verify_recovery_code(int $user_id, string $inputCode): bool
    {
        $hashed = get_user_meta($user_id, 'dfh_2fa_recovery_hashes', true);
        if (! is_array($hashed)) {
            return false;
        }
        $clean = strtoupper(trim($inputCode));
        foreach ($hashed as $idx => $hash) {
            if (is_string($hash) && wp_check_password($clean, $hash)) {
                unset($hashed[$idx]);
                update_user_meta($user_id, 'dfh_2fa_recovery_hashes', array_values($hashed));

                return true;
            }
        }

        return false;
    }

    private static function base32_decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret));
        $bits = '';
        for ($i = 0; $i < strlen($secret); $i++) {
            $pos = strpos(self::ALPHABET, $secret[$i]);
            if ($pos !== false) {
                $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
            }
        }
        $bytes = '';
        for ($i = 0; $i + 8 <= strlen($bits); $i += 8) {
            $bytes .= chr(bindec(substr($bits, $i, 8)));
        }

        return $bytes;
    }
}
