<?php

namespace Tests\Feature;

use App\Support\StreamPath;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * StreamPath: laikino failo kelias vienoje vietoje (phpstan 8).
 */
class StreamPathTest extends TestCase
{
    public function test_a_temporary_file_gives_its_real_path(): void
    {
        $file = tmpfile();
        $this->assertNotFalse($file);
        fwrite($file, 'abc');

        $path = StreamPath::of($file);

        $this->assertFileExists($path);
        $this->assertSame('abc', file_get_contents($path));

        fclose($file);
    }

    public function test_a_stream_without_a_file_path_is_an_error(): void
    {
        $memory = fopen('php://memory', 'r+');
        $this->assertNotFalse($memory);

        try {
            $this->expectException(RuntimeException::class);

            StreamPath::of($memory);
        } finally {
            fclose($memory);
        }
    }
}
