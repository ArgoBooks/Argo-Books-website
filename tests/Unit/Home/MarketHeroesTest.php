<?php
declare(strict_types=1);

namespace Tests\Unit\Home;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/country_names.php';

/** The home page hero for each visitor's country, whose title lines each stay on one row on a wide screen. */
final class MarketHeroesTest extends TestCase
{
    /** @return array<string,array<string,mixed>> */
    private static function heroes(): array
    {
        return require PROJECT_ROOT . '/shared/data/market-heroes.php';
    }

    /** @return array<string,array{0:string,1:array<string,mixed>}> */
    public static function heroProvider(): array
    {
        $rows = [];
        foreach (self::heroes() as $code => $hero) {
            $rows["$code English"] = [$code, $hero];
            if ($hero['local'] !== null) {
                $rows["$code {$hero['local']['language']}"] = [$code, $hero['local']];
            }
        }
        return $rows;
    }

    #[DataProvider('heroProvider')]
    public function test_hero_fits_the_home_page(string $code, array $hero): void
    {
        $this->assertCount(3, $hero['lines'], "$code needs three title lines");
        foreach ($hero['lines'] as $line) {
            $this->assertNotSame('', trim($line), "$code has an empty title line");
            $this->assertLessThanOrEqual(22, mb_strlen($line), "$code title line is too long: $line");
        }
        $this->assertNotSame('', trim($hero['subtitle']), "$code has no subtitle");
        $this->assertLessThanOrEqual(220, mb_strlen($hero['subtitle']), "$code subtitle is too long");
    }

    #[DataProvider('heroProvider')]
    public function test_hero_has_no_dash_between_clauses(string $code, array $hero): void
    {
        foreach ([...$hero['lines'], $hero['subtitle']] as $text) {
            $this->assertStringNotContainsString("\u{2014}", $text, "$code uses an em dash: $text");
            $this->assertDoesNotMatchRegularExpression('/(^|\s)[-\x{2013}](\s|$)/u', $text, "$code uses a dash between clauses: $text");
        }
    }

    public function test_every_hero_is_for_a_real_country(): void
    {
        foreach (array_keys(self::heroes()) as $code) {
            $this->assertMatchesRegularExpression('/^[A-Z]{2}$/', $code);
            $this->assertNotSame($code, country_name($code), "$code is not an ISO 3166 country code");
        }
    }

    public function test_every_local_hero_names_its_language(): void
    {
        foreach (self::heroes() as $code => $hero) {
            if ($hero['local'] !== null) {
                $this->assertMatchesRegularExpression('/^[a-z]{2,3}(-[A-Z][a-z]{3})?(-[A-Z]{2})?$/', $hero['local']['language'], "$code has no usable language tag");
                $this->assertNotSame('en', $hero['local']['language'], "$code keeps its English hero outside 'local'");
            }
        }
    }
}
