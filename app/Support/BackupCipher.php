<?php

namespace App\Support;

use RuntimeException;

/**
 * Encrypts backup files with a password, a piece at a time (large files never sit in memory).
 *
 * File: "AVRSBK1\n", salt (16 bytes), Argon2id cost (2 × uint32), secretstream header (24 bytes),
 * then 64 KiB pieces sealed with XChaCha20-Poly1305 (libsodium secretstream). The last piece is
 * marked final, so a cut-off or changed file is refused instead of restored half-way.
 */
class BackupCipher
{
    public const MAGIC = "AVRSBK1\n";

    protected const CHUNK = 65536;

    public static function encrypt(string $from, string $to, string $password): void
    {
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $ops = SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE;
        $mem = SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE;
        $key = self::key($password, $salt, $ops, $mem);
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);

        $in = fopen($from, 'rb');
        $out = fopen($to, 'wb');
        if (! $in || ! $out) {
            throw new RuntimeException('Could not open the backup file to encrypt it.');
        }
        fwrite($out, self::MAGIC.$salt.pack('VV', $ops, intdiv($mem, 1024)).$header);

        $chunk = (string) fread($in, self::CHUNK);
        do {
            $next = feof($in) ? '' : (string) fread($in, self::CHUNK);
            $last = $next === '' && feof($in);
            fwrite($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $last
                ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE));
            $chunk = $next;
        } while (! $last);

        fclose($in);
        fclose($out);
        sodium_memzero($key);
    }

    /** @throws RuntimeException when the password is wrong or the file is damaged */
    public static function decrypt(string $from, string $to, string $password): void
    {
        $in = fopen($from, 'rb');
        if (! $in || fread($in, strlen(self::MAGIC)) !== self::MAGIC) {
            throw new RuntimeException('This is not an encrypted AivraSol backup.');
        }
        $salt = fread($in, SODIUM_CRYPTO_PWHASH_SALTBYTES);
        ['ops' => $ops, 'mem' => $memKiB] = unpack('Vops/Vmem', (string) fread($in, 8));
        if ($ops < 1 || $ops > 10 || $memKiB < 8 || $memKiB > 1024 * 1024) {
            throw new RuntimeException('The backup header is damaged.');
        }
        $header = fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        $key = self::key($password, $salt, $ops, $memKiB * 1024);
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
        sodium_memzero($key);

        $out = fopen($to, 'wb');
        $final = false;
        while (! feof($in)) {
            $piece = (string) fread($in, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
            if ($piece === '') {
                break;
            }
            if ($final) {
                throw new RuntimeException('The backup has extra data after its end. It may have been changed.');
            }
            $opened = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $piece);
            if ($opened === false) {
                fclose($out);
                @unlink($to);
                throw new RuntimeException('Wrong password, or the backup file is damaged.');
            }
            [$plain, $tag] = $opened;
            fwrite($out, $plain);
            $final = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
        }
        fclose($in);
        fclose($out);

        if (! $final) {
            @unlink($to);
            throw new RuntimeException('The backup is incomplete (cut off before its end).');
        }
    }

    public static function isEncrypted(string $path): bool
    {
        $f = @fopen($path, 'rb');

        return $f && fread($f, strlen(self::MAGIC)) === self::MAGIC;
    }

    protected static function key(string $password, string $salt, int $ops, int $mem): string
    {
        if ($password === '') {
            throw new RuntimeException('No backup password given.');
        }

        return sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, $password, $salt, $ops, $mem, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
    }
}
