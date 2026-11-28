<?php

namespace App\Services\Platform\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;

/**
 * Batch 5b: TOTP (RFC 6238, SHA-1, 6 digit, 30 detik) tanpa paket tambahan, cocok dengan Google Authenticator,
 * Microsoft Authenticator, Authy, dan sejenisnya. Juga mengurus kode pemulihan sekali pakai.
 */
class TotpService
{
    public const PERIODE = 30;

    public const DIGIT = 6;

    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generateSecret(int $bytes = 20): string
    {
        return $this->base32Encode(random_bytes($bytes));
    }

    /** Kode 6 digit untuk satu langkah waktu. */
    public function codeForStep(string $secretBase32, int $step): string
    {
        $key = $this->base32Decode($secretBase32);
        $counter = pack('N2', ($step >> 32) & 0xFFFFFFFF, $step & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $bin = (ord($hash[$offset]) & 0x7F) << 24
            | (ord($hash[$offset + 1]) & 0xFF) << 16
            | (ord($hash[$offset + 2]) & 0xFF) << 8
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($bin % (10 ** self::DIGIT)), self::DIGIT, '0', STR_PAD_LEFT);
    }

    public function stepAt(int $timestamp): int
    {
        return intdiv($timestamp, self::PERIODE);
    }

    /**
     * Cocokkan kode dengan langkah waktu sekarang +/- $window. Mengembalikan langkah yang cocok, atau null.
     * Langkah yang sudah pernah dipakai ($lastStep) ditolak supaya satu kode tidak bisa dipakai dua kali.
     */
    public function verify(string $secretBase32, string $input, ?int $lastStep = null, int $window = 1, ?int $now = null): ?int
    {
        $code = preg_replace('/\D+/', '', $input) ?? '';
        if (strlen($code) !== self::DIGIT) {
            return null;
        }

        $current = $this->stepAt($now ?? time());
        for ($i = -$window; $i <= $window; $i++) {
            $step = $current + $i;
            if ($lastStep !== null && $step <= $lastStep) {
                continue;
            }
            if (hash_equals($this->codeForStep($secretBase32, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public function otpauthUri(string $secretBase32, string $email, string $issuer = 'Kasira'): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $email)
            . '?secret=' . $secretBase32
            . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=' . self::DIGIT . '&period=' . self::PERIODE;
    }

    // ---- Penyimpanan rahasia dan kode pemulihan pada User ----

    public function secretOf(User $user): ?string
    {
        $raw = $user->getAttribute('two_factor_secret');
        if (! $raw) {
            return null;
        }

        try {
            return Crypt::decryptString($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    public function storeSecret(User $user, string $secret): void
    {
        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    public function clear(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /**
     * Buat kode pemulihan baru, simpan hash-nya, kembalikan teks aslinya (hanya ditampilkan sekali).
     *
     * @return array<int, string>
     */
    public function regenerateRecoveryCodes(User $user, int $jumlah = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $jumlah; $i++) {
            $hex = bin2hex(random_bytes(5));
            $codes[] = substr($hex, 0, 5) . '-' . substr($hex, 5, 5);
        }

        $user->forceFill([
            'two_factor_recovery_codes' => json_encode(array_map(fn (string $c) => $this->hashRecovery($c), $codes)),
        ])->save();

        return $codes;
    }

    /** Pakai satu kode pemulihan. Berhasil bila cocok; kode itu dihapus supaya tidak bisa dipakai lagi. */
    public function consumeRecoveryCode(User $user, string $input): bool
    {
        $stored = json_decode((string) $user->getAttribute('two_factor_recovery_codes'), true);
        if (! is_array($stored) || $stored === []) {
            return false;
        }

        $hash = $this->hashRecovery($input);
        foreach ($stored as $i => $h) {
            if (is_string($h) && hash_equals($h, $hash)) {
                unset($stored[$i]);
                $user->forceFill(['two_factor_recovery_codes' => json_encode(array_values($stored))])->save();

                return true;
            }
        }

        return false;
    }

    public function recoveryCodesLeft(User $user): int
    {
        $stored = json_decode((string) $user->getAttribute('two_factor_recovery_codes'), true);

        return is_array($stored) ? count($stored) : 0;
    }

    private function hashRecovery(string $code): string
    {
        $norm = strtolower(preg_replace('/[^0-9a-z]/i', '', $code) ?? '');

        return hash_hmac('sha256', $norm, (string) config('app.key'));
    }

    // ---- Base32 (RFC 4648, tanpa padding) ----

    public function base32Encode(string $data): string
    {
        $bits = '';
        foreach (str_split($data) as $ch) {
            $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::BASE32[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $out;
    }

    public function base32Decode(string $text): string
    {
        $text = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $text) ?? '');
        $bits = '';
        foreach (str_split($text) as $ch) {
            $bits .= str_pad(decbin(strpos(self::BASE32, $ch)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
