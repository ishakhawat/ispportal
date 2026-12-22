<?php

namespace App\Support;

use Generator;
use RuntimeException;

/**
 * A gzipped stream encrypted with XChaCha20-Poly1305 (libsodium secretstream), written
 * and read in small pieces so its size does not matter. Reading fails on a wrong key,
 * a changed byte or a missing end.
 */
class EncryptedArchive
{
    private const CHUNK = 65536;

    private string $buffer = '';

    private string $state;

    private \DeflateContext $gzip;

    /**
     * @param  resource  $stream
     */
    public function __construct(private $stream, string $key)
    {
        [$this->state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        $this->gzip = deflate_init(ZLIB_ENCODING_GZIP) ?: throw new RuntimeException('Compression could not start.');
        $this->put($header);
    }

    public function write(string $bytes): void
    {
        $this->buffer .= deflate_add($this->gzip, $bytes, ZLIB_NO_FLUSH);

        while (strlen($this->buffer) > self::CHUNK) {
            $this->push(substr($this->buffer, 0, self::CHUNK), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
            $this->buffer = substr($this->buffer, self::CHUNK);
        }
    }

    public function finish(): void
    {
        $this->buffer .= deflate_add($this->gzip, '', ZLIB_FINISH);

        while (strlen($this->buffer) > self::CHUNK) {
            $this->push(substr($this->buffer, 0, self::CHUNK), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
            $this->buffer = substr($this->buffer, self::CHUNK);
        }

        $this->push($this->buffer, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
    }

    /**
     * @param  resource  $stream
     * @return Generator<int, string>
     */
    public static function read($stream, string $key): Generator
    {
        $header = (string) stream_get_contents($stream, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);

        if (strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
            throw new RuntimeException('The backup is damaged: it is empty or cut off.');
        }

        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
        $gzip = inflate_init(ZLIB_ENCODING_GZIP) ?: throw new RuntimeException('Decompression could not start.');
        $tag = null;

        while (($chunk = (string) stream_get_contents($stream, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)) !== '') {
            $opened = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL || strlen($chunk) < SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES
                ? false
                : sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);

            if ($opened === false) {
                throw new RuntimeException('The backup does not open: the key is wrong or the file was changed.');
            }

            [$plain, $tag] = $opened;
            $bytes = inflate_add($gzip, $plain);

            if ($bytes === false) {
                throw new RuntimeException('The backup is damaged: it does not decompress.');
            }

            yield $bytes;
        }

        if ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
            throw new RuntimeException('The backup is damaged: its end is missing.');
        }
    }

    private function push(string $plain, int $tag): void
    {
        $this->put(sodium_crypto_secretstream_xchacha20poly1305_push($this->state, $plain, '', $tag));
    }

    private function put(string $bytes): void
    {
        // A full disk writes less than asked without an error.
        if (fwrite($this->stream, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('The backup could not be written: is the disk full?');
        }
    }
}
