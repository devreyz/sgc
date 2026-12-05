<?php

namespace Tests\Unit;

use App\Support\CampoDot;
use PHPUnit\Framework\TestCase;

final class CampoDotTest extends TestCase
{
    public function test_geometry_and_crc_match_the_v5_reader(): void
    {
        $vectors = [
            'A7K4' => '0101000111100110010001111010',
            '0000' => '0000000000000000000000000000',
            'ZZZZ' => '1111111111111111111101100011',
            '1M9Q' => '0000110100010011011100101010',
            '7H2P' => '0011110001000101011010100001',
            'ABCD' => '0101001011011000110100101101',
        ];
        foreach ($vectors as $code => $expected) {
            $code = (string) $code;
            $this->assertSame($expected, implode('', CampoDot::bits($code)));
            $svg = CampoDot::svg($code);
            $this->assertSame(32, substr_count($svg, '<circle '));
            $this->assertSame(4, substr_count($svg, '<path '));
            $this->assertStringContainsString('width="28mm" height="28mm"', $svg);
            $this->assertStringNotContainsString('<text', $svg);
        }
    }

    public function test_alphabet_and_compact_identifier(): void
    {
        foreach (str_split(CampoDot::ALPHABET) as $char) {
            $this->assertTrue(CampoDot::valid(str_repeat($char, 4)));
        }
        foreach (['ABCI', 'ABCL', 'ABCO', 'ABCU', 'ABC', 'ABCDE', 'ab12'] as $bad) {
            $this->assertFalse(CampoDot::valid($bad));
        }
        $this->assertSame(43, strlen(CampoDot::compact(str_repeat('a', 64))));
        for ($i = 0; $i < 32; $i++) {
            $this->assertTrue(CampoDot::valid(CampoDot::generate()));
        }
    }
}
