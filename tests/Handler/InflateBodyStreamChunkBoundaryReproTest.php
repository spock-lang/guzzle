<?php

declare(strict_types=1);

namespace GuzzleHttp\Tests\Handler;

use GuzzleHttp\Handler\InflateBodyStream;
use GuzzleHttp\Psr7\FnStream;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;

/**
 * Regression tests for InflateBodyStream chunk-boundary invariance on raw
 * deflate streams with a zlib-like 2-byte prefix and rejection of 1-byte
 * invalid compressed bodies.
 */
final class InflateBodyStreamChunkBoundaryReproTest extends TestCase
{
    public function testSplitRawDeflateWithZlibLikeHeaderDecodesIdenticallyToSingleChunk(): void
    {
        // Same raw deflate stream with a valid 2-byte zlib header (0x78 0x01)
        // that InflateBodyStreamTest::deflateBodyProvider decodes to "A".
        $raw = (string) \hex2bin('780100feff41010000ffff');

        self::assertSame('A', (string) new InflateBodyStream(self::pieces([$raw]), true));

        // Splitting right after the 2-byte header (or delivering 1 byte at a time)
        // must decode to the exact same payload instead of throwing INVALID_DATA.
        self::assertSame(
            'A',
            (string) new InflateBodyStream(self::pieces([\substr($raw, 0, 2), \substr($raw, 2)]), true)
        );
        self::assertSame(
            'A',
            (string) new InflateBodyStream(self::pieces(\str_split($raw, 1)), true)
        );
    }

    public function testSingleByteInvalidCompressedBodyIsRejected(): void
    {
        foreach ([false, true] as $deflate) {
            $stream = new InflateBodyStream(self::pieces(['X']), $deflate);
            try {
                $stream->getContents();
                self::fail('Expected RuntimeException for 1-byte invalid compressed body');
            } catch (\RuntimeException $e) {
                self::assertSame(
                    'Unable to decode the response body: invalid gzip or deflate data',
                    $e->getMessage()
                );
            }
            self::assertFalse($stream->eof());
        }
    }

    /**
     * @param list<string> $pieces
     */
    private static function pieces(array $pieces): StreamInterface
    {
        return new FnStream([
            'read' => static function () use (&$pieces): string {
                return \array_shift($pieces) ?? '';
            },
            'eof' => static function () use (&$pieces): bool {
                return $pieces === [];
            },
            'isReadable' => static function (): bool {
                return true;
            },
            'isWritable' => static function (): bool {
                return false;
            },
            'isSeekable' => static function (): bool {
                return false;
            },
        ]);
    }
}
