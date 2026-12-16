<?php

namespace App\Services\Payment;

/**
 * Dựng chuỗi mã QR chuyển khoản theo chuẩn VietQR (EMVCo, NAPAS 247).
 * Quét bằng ứng dụng ngân hàng bất kỳ sẽ điền sẵn ngân hàng, số tài khoản,
 * số tiền và nội dung chuyển khoản. Không cần gọi dịch vụ bên ngoài.
 */
class VietQrPayload
{
    private const NAPAS_GUID = 'A000000727';

    private const SERVICE_TO_ACCOUNT = 'QRIBFTTA';

    public static function build(string $bankBin, string $accountNo, int $amount, string $content): string
    {
        $beneficiary = self::field('00', $bankBin) . self::field('01', $accountNo);
        $merchant = self::field('00', self::NAPAS_GUID)
            . self::field('01', $beneficiary)
            . self::field('02', self::SERVICE_TO_ACCOUNT);

        $payload = self::field('00', '01')
            . self::field('01', $amount > 0 ? '12' : '11')
            . self::field('38', $merchant)
            . self::field('53', '704')
            . ($amount > 0 ? self::field('54', (string) $amount) : '')
            . self::field('58', 'VN')
            . ($content !== '' ? self::field('62', self::field('08', $content)) : '')
            . '6304';

        return $payload . self::crc16($payload);
    }

    private static function field(string $id, string $value): string
    {
        return $id . str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT) . $value;
    }

    /** CRC-16/CCITT-FALSE (đa thức 0x1021, giá trị đầu 0xFFFF) theo chuẩn EMVCo. */
    private static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        $length = strlen($data);
        for ($i = 0; $i < $length; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
