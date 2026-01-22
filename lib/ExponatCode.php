<?php

/**
 * Simple ID obfuscation for public URLs
 * Converts numeric IDs to short alphanumeric codes
 */
class ExponatCode {
    private const SECRET = 'museum2024-secret-key-change-this'; // Ändere diesen Wert!
    private const ALPHABET = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /**
     * Encode an ID to a short code
     */
    public static function encode(int $id): string {
        // Fester XOR-Key basierend auf Secret
        $xorKey = crc32(self::SECRET) & 0xFFFF;

        // ID verschleiern
        $obfuscated = $id ^ $xorKey;

        // Base62 Kodierung + Checksum
        return self::base62Encode($obfuscated) . self::checksum($id);
    }

    /**
     * Decode a code back to an ID
     */
    public static function decode(string $code): ?int {
        if (strlen($code) < 2) {
            return null;
        }

        // Checksum trennen
        $checksum = substr($code, -1);
        $encoded = substr($code, 0, -1);

        // Base62 Dekodierung
        $obfuscated = self::base62Decode($encoded);
        if ($obfuscated === null) {
            return null;
        }

        // XOR-Key (identisch wie beim Encoding)
        $xorKey = crc32(self::SECRET) & 0xFFFF;

        // ID wiederherstellen (XOR ist symmetrisch)
        $id = $obfuscated ^ $xorKey;

        // Checksum validieren
        if (self::checksum($id) !== $checksum) {
            return null;
        }

        return $id;
    }

    /**
     * Generate single-character checksum
     */
    private static function checksum(int $id): string {
        $alphabet = self::ALPHABET;
        return $alphabet[($id * 7) % strlen($alphabet)];
    }

    /**
     * Encode number to base62
     */
    private static function base62Encode(int $num): string {
        if ($num === 0) {
            return '0';
        }

        $alphabet = self::ALPHABET;
        $base = strlen($alphabet);
        $result = '';

        while ($num > 0) {
            $result = $alphabet[$num % $base] . $result;
            $num = intdiv($num, $base);
        }

        return $result;
    }

    /**
     * Decode base62 to number
     */
    private static function base62Decode(string $str): ?int {
        $alphabet = self::ALPHABET;
        $base = strlen($alphabet);
        $result = 0;
        $len = strlen($str);

        for ($i = 0; $i < $len; $i++) {
            $char = $str[$i];
            $pos = strpos($alphabet, $char);

            if ($pos === false) {
                return null;
            }

            $result = $result * $base + $pos;
        }

        return $result;
    }
}
