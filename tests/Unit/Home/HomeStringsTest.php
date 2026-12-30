<?php
declare(strict_types=1);

namespace Tests\Unit\Home;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/resources/includes/i18n.php';
require_once PROJECT_ROOT . '/shared/home-hero.php';
require_once PROJECT_ROOT . '/config/pricing.php';

/** Each translated home page has every string the English one has, and each visitor gets the headline and language bar meant for them. */
final class HomeStringsTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['site_lang']);
    }

    /** @return array<string,mixed> */
    private static function strings(string $lang): array
    {
        return require PROJECT_ROOT . '/shared/lang/' . $lang . '.php';
    }

    /** @return array<string,mixed> */
    private static function flat(array $strings): array
    {
        return array_diff_key($strings, ['phrases' => true]);
    }

    /** @return list<string> */
    private static function placeholders(string $text): array
    {
        preg_match_all('/\{\/?[a-z_]+\}/', $text, $m);
        $found = $m[0];
        sort($found);
        return $found;
    }

    /** @return array<string,array{0:string}> */
    public static function translatedProvider(): array
    {
        $rows = [];
        foreach (array_keys(site_languages()) as $lang) {
            if ($lang !== 'en') {
                $rows[$lang] = [$lang];
            }
        }
        return $rows;
    }

    /** @return array<string,array{0:string}> */
    public static function everyLanguageProvider(): array
    {
        return ['en' => ['en']] + self::translatedProvider();
    }

    #[DataProvider('translatedProvider')]
    public function test_language_has_a_strings_file_and_a_page(string $lang): void
    {
        $this->assertFileExists(PROJECT_ROOT . "/shared/lang/$lang.php");
        $page = PROJECT_ROOT . "/$lang/index.php";
        $this->assertFileExists($page);
        $this->assertStringContainsString("set_site_lang('$lang')", file_get_contents($page));
    }

    #[DataProvider('translatedProvider')]
    public function test_strings_file_has_exactly_the_english_keys(string $lang): void
    {
        $en = self::strings('en');
        $tr = self::strings($lang);
        $this->assertSame([], array_keys(array_diff_key(self::flat($en), self::flat($tr))), "$lang is missing strings");
        $this->assertSame([], array_keys(array_diff_key(self::flat($tr), self::flat($en))), "$lang has strings English does not");
        $this->assertSame([], array_keys(array_diff_key($en['phrases'], $tr['phrases'] ?? [])), "$lang is missing phrases");
        $this->assertSame([], array_keys(array_diff_key($tr['phrases'] ?? [], $en['phrases'])), "$lang has phrases English does not");
    }

    #[DataProvider('translatedProvider')]
    public function test_every_string_keeps_the_english_placeholders(string $lang): void
    {
        $en = self::strings('en');
        $tr = self::strings($lang);
        foreach ([[self::flat($en), self::flat($tr)], [$en['phrases'], $tr['phrases'] ?? []]] as [$want, $have]) {
            foreach ($want as $key => $english) {
                $this->assertIsString($have[$key] ?? null, "$lang '$key' is not a string");
                $this->assertNotSame('', trim($have[$key]), "$lang '$key' is empty");
                $this->assertSame(self::placeholders($english), self::placeholders($have[$key]), "$lang '$key' has other placeholders than the English");
            }
        }
    }

    #[DataProvider('everyLanguageProvider')]
    public function test_no_string_has_a_dash_between_clauses(string $lang): void
    {
        $tr = self::strings($lang);
        foreach ([...array_values(self::flat($tr)), ...array_values($tr['phrases'])] as $text) {
            $this->assertStringNotContainsString("\u{2014}", $text, "$lang uses an em dash: $text");
            $this->assertDoesNotMatchRegularExpression('/(^|\s)[-\x{2013}](\s|$)/u', $text, "$lang uses a dash between clauses: $text");
        }
    }

    #[DataProvider('everyLanguageProvider')]
    public function test_general_hero_fits_the_home_page(string $lang): void
    {
        $tr = self::strings($lang);
        foreach (['hero.line1', 'hero.line2', 'hero.line3'] as $key) {
            $this->assertLessThanOrEqual(22, mb_strlen($tr[$key]), "$lang $key is too long: {$tr[$key]}");
        }
        $this->assertLessThanOrEqual(220, mb_strlen($tr['hero.subtitle']), "$lang hero subtitle is too long");
    }

    public function test_second_language_heroes_fit_and_can_be_shown(): void
    {
        $heroes = require PROJECT_ROOT . '/shared/data/market-heroes.php';
        foreach (require PROJECT_ROOT . '/shared/data/market-heroes-languages.php' as $country => $byLang) {
            $this->assertArrayHasKey($country, $heroes, "$country has no English hero");
            foreach ($byLang as $lang => $hero) {
                $this->assertNotSame('en', $lang);
                $this->assertArrayHasKey($lang, site_languages(), "$country has a hero for a language with no home page: $lang");
                $this->assertSame("$lang-$country", $hero['language'], "$country $lang hero has the wrong language tag");
                $local = $heroes[$country]['local'] ?? null;
                $this->assertFalse($local !== null && explode('-', $local['language'])[0] === $lang, "$country $lang hero is never shown, because the country's local hero is in $lang");
                $this->assertCount(3, $hero['lines'], "$country $lang hero needs three title lines");
                foreach ($hero['lines'] as $line) {
                    $this->assertNotSame('', trim($line));
                    $this->assertLessThanOrEqual(22, mb_strlen($line), "$country $lang title line is too long: $line");
                }
                $this->assertLessThanOrEqual(220, mb_strlen($hero['subtitle']), "$country $lang subtitle is too long");
                foreach ([...$hero['lines'], $hero['subtitle']] as $text) {
                    $this->assertStringNotContainsString("\u{2014}", $text);
                    $this->assertDoesNotMatchRegularExpression('/(^|\s)[-\x{2013}](\s|$)/u', $text, "$country $lang uses a dash between clauses: $text");
                }
            }
        }
    }

    public function test_every_plan_feature_has_a_phrase(): void
    {
        $plans = json_decode(file_get_contents(PROJECT_ROOT . '/config/plans.json'), true);
        $phrases = self::strings('en')['phrases'];
        array_walk_recursive($plans, function ($value, $key) use ($phrases) {
            if (($key === 'label' || $key === 'detail') && is_string($value)) {
                $this->assertArrayHasKey($value, $phrases, "No phrase for the plan feature: $value");
            }
        });
    }

    public function test_every_tax_note_has_a_phrase(): void
    {
        $phrases = self::strings('en')['phrases'];
        foreach (premium_stripe_tax_countries() as $country) {
            foreach ([true, false] as $included) {
                $note = premium_tax_note($country, $included);
                $this->assertArrayHasKey($note, $phrases, "No phrase for $country's tax note: $note");
            }
        }
    }

    public function test_phrase_keeps_the_number_it_was_given(): void
    {
        set_site_lang('de');
        $template = self::strings('de')['phrases']['Send {free_invoice_monthly_limit} invoices a month'];
        $this->assertSame(strtr($template, ['{free_invoice_monthly_limit}' => '7']), t_text('Send 7 invoices a month'));
        $this->assertSame('Something with no phrase', t_text('Something with no phrase'));
    }

    /** @return array<string,array{0:string,1:?string}> */
    public static function acceptLanguageProvider(): array
    {
        return [
            'Spanish first' => ['es-ES,es;q=0.9,en;q=0.8', 'es'],
            'English first' => ['en-US,en;q=0.9,es;q=0.8', null],
            'region only' => ['pt-BR', 'pt'],
            'skips a language with no page' => ['nb-NO,nb;q=0.9,sv;q=0.8,en;q=0.5', 'sv'],
            'none of them' => ['zh-CN,zh;q=0.9', null],
            'ranked by quality, not order' => ['en;q=0.5,fr;q=0.9', 'fr'],
            'refused language' => ['de;q=0,ja', 'ja'],
            'upper case' => ['JA-JP', 'ja'],
            'wildcard' => ['*', null],
            'empty' => ['', null],
        ];
    }

    #[DataProvider('acceptLanguageProvider')]
    public function test_language_bar_offers_the_browser_language(string $header, ?string $expected): void
    {
        $this->assertSame($expected, preferred_site_lang($header));
    }

    /** @return array<string,array{0:?string,1:string,2:string}> */
    public static function heroChoiceProvider(): array
    {
        return [
            'Mexico on the Spanish page' => ['MX', 'es', 'local'],
            'Spain on the Spanish page' => ['ES', 'es', 'local'],
            'Brazil on the Portuguese page' => ['BR', 'pt', 'local'],
            'Austria on the German page' => ['AT', 'de', 'local'],
            'Switzerland on the German page' => ['CH', 'de', 'local'],
            'Belgium on the Dutch page' => ['BE', 'nl', 'local'],
            'Japan on the Japanese page' => ['JP', 'ja', 'local'],
            'Belgium on the French page' => ['BE', 'fr', 'second'],
            'Canada on the French page' => ['CA', 'fr', 'second'],
            'Switzerland on the French page' => ['CH', 'fr', 'second'],
            'Switzerland on the Italian page' => ['CH', 'it', 'second'],
            'Finland on the Swedish page' => ['FI', 'sv', 'second'],
            'United States on the Spanish page' => ['US', 'es', 'general'],
            'Germany on the French page' => ['DE', 'fr', 'general'],
            'unknown country on the Japanese page' => [null, 'ja', 'general'],
            'Mexico on the English page' => ['MX', 'en', 'english'],
            'Canada on the English page' => ['CA', 'en', 'english'],
            'unknown country on the English page' => [null, 'en', 'general'],
        ];
    }

    #[DataProvider('heroChoiceProvider')]
    public function test_visitor_gets_the_hero_for_their_country_and_page(?string $country, string $lang, string $source): void
    {
        $heroes = require PROJECT_ROOT . '/shared/data/market-heroes.php';
        $strings = self::strings($lang);
        $expected = match ($source) {
            'local' => $heroes[$country]['local'],
            'second' => (require PROJECT_ROOT . '/shared/data/market-heroes-languages.php')[$country][$lang],
            'english' => ['lines' => $heroes[$country]['lines'], 'subtitle' => $heroes[$country]['subtitle'], 'language' => 'en'],
            'general' => ['lines' => [$strings['hero.line1'], $strings['hero.line2'], $strings['hero.line3']], 'subtitle' => $strings['hero.subtitle'], 'language' => $lang],
        };
        $hero = home_hero($country, $lang);
        $this->assertSame($expected['lines'], $hero['lines']);
        $this->assertSame($expected['subtitle'], $hero['subtitle']);
        $this->assertSame($expected['language'], $hero['language']);
        if ($source === 'local') {
            $this->assertSame($lang, explode('-', $hero['language'])[0]);
        }
    }
}
