<?php
declare(strict_types=1);

namespace Tests\Unit\Home;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/resources/includes/i18n.php';

/** Each translated inner page has a page in its language folder and every string the English page has. */
final class PageStringsTest extends TestCase
{
    /** @return array<string,mixed> */
    private static function strings(string $folder, string $lang): array
    {
        return require PROJECT_ROOT . "/shared/lang/$folder/$lang.php";
    }

    /** @return array<string,string> */
    private static function flat(array $strings): array
    {
        return array_diff_key($strings, ['phrases' => true]) + ($strings['phrases'] ?? []);
    }

    /** @return list<string> */
    private static function placeholders(string $text): array
    {
        preg_match_all('/\{\/?[a-z_]+\}/', $text, $m);
        $found = $m[0];
        sort($found);
        return $found;
    }

    /** @return list<string> */
    private static function folders(): array
    {
        return array_map(fn (string $dir) => basename($dir), glob(PROJECT_ROOT . '/shared/lang/*', GLOB_ONLYDIR));
    }

    /** @return array<string,array{0:string,1:string}> */
    public static function pageProvider(): array
    {
        $rows = [];
        foreach (site_translated_pages() as $page => $langs) {
            foreach ($langs as $lang) {
                $rows["$lang/$page"] = [$page, $lang];
            }
        }
        return $rows;
    }

    /** @return array<string,array{0:string,1:string}> */
    public static function stringsProvider(): array
    {
        $rows = [];
        foreach (self::folders() as $folder) {
            foreach (glob(PROJECT_ROOT . "/shared/lang/$folder/*.php") as $file) {
                $lang = basename($file, '.php');
                $rows["$folder/$lang"] = [$folder, $lang];
            }
        }
        return $rows;
    }

    #[DataProvider('pageProvider')]
    public function test_translated_page_sets_its_language_and_renders_the_english_template(string $page, string $lang): void
    {
        $file = PROJECT_ROOT . "/$lang/{$page}index.php";
        $this->assertFileExists($file);
        $source = file_get_contents($file);
        $this->assertStringContainsString("set_site_lang('$lang')", $source);
        $this->assertStringContainsString("/{$page}index.php'", $source);
        $this->assertStringContainsString("set_site_page('$page')", file_get_contents(PROJECT_ROOT . "/{$page}index.php"));
    }

    #[DataProvider('stringsProvider')]
    public function test_strings_file_matches_the_english_one(string $folder, string $lang): void
    {
        $en = self::flat(self::strings($folder, 'en'));
        $tr = self::flat(self::strings($folder, $lang));
        $this->assertSame([], array_keys(array_diff_key($en, $tr)), "$folder/$lang is missing strings");
        $this->assertSame([], array_keys(array_diff_key($tr, $en)), "$folder/$lang has strings English does not");
        foreach ($en as $key => $english) {
            $this->assertIsString($tr[$key] ?? null, "$folder/$lang '$key' is not a string");
            $this->assertNotSame('', trim($tr[$key]), "$folder/$lang '$key' is empty");
            $this->assertSame(self::placeholders($english), self::placeholders($tr[$key]), "$folder/$lang '$key' has other placeholders than the English");
        }
    }

    #[DataProvider('stringsProvider')]
    public function test_no_string_has_a_dash_between_clauses(string $folder, string $lang): void
    {
        foreach (self::flat(self::strings($folder, $lang)) as $text) {
            $this->assertStringNotContainsString("\u{2014}", $text, "$folder/$lang uses an em dash: $text");
            $this->assertDoesNotMatchRegularExpression('/(^|\s)[-\x{2013}](\s|$)/u', $text, "$folder/$lang uses a dash between clauses: $text");
        }
    }

    public function test_page_keys_never_shadow_the_home_page_keys(): void
    {
        $home = array_keys(require PROJECT_ROOT . '/shared/lang/en.php');
        foreach (self::folders() as $folder) {
            $keys = array_keys(array_diff_key(self::strings($folder, 'en'), ['phrases' => true]));
            $this->assertSame([], array_values(array_intersect($home, $keys)), "$folder reuses a home page key");
        }
    }
}
