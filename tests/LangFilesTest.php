<?php declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Validates language files of the core and of the extensions.
 *
 * Checks: JSON syntax, duplicated keys, UTF-8 encoding, metadata of the core files,
 * value shapes, placeholder consistency and key sets of the extensions.
 */
class LangFilesTest extends TestCase
{
    private const REFERENCE_FILE = 'en.json';
    private const PLACEHOLDER_PATTERN = '/%(?:\d+\$)?[sd]/';

    /**
     * All language files: core ones and ones of the extensions.
     * Used by checks which make no difference between core and extensions.
     */
    public static function allLangFilesProvider(): array
    {
        $data = [];
        foreach (self::coreLangFiles() as $name => $item) {
            $data['core/' . $name] = $item;
        }
        foreach (self::extensionLangFiles() as $name => $item) {
            $data['ext/' . $name] = $item;
        }
        return $data;
    }

    public static function coreLangFilesProvider(): array
    {
        return self::coreLangFiles();
    }

    public static function extensionLangFilesProvider(): array
    {
        return self::extensionLangFiles();
    }

    public static function extensionLangDirsProvider(): array
    {
        $data = [];
        foreach (self::extensionLangDirs() as $dir) {
            $data[self::extensionName($dir)] = [$dir];
        }
        return $data;
    }

    #[DataProvider('allLangFilesProvider')]
    public function testLangFileIsValidJson(string $file): void
    {
        $label = self::label($file);
        try {
            $data = self::readJson($file, $label);
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage());
            return;
        }
        $this->assertNotEmpty($data, $label . ': no keys found');
    }

    #[DataProvider('allLangFilesProvider')]
    public function testLangFileIsUtf8WithoutBom(string $file): void
    {
        $label = self::label($file);
        $content = self::readFile($file, $label);

        $this->assertStringStartsNotWith("\xEF\xBB\xBF", $content, $label . ': file starts with a UTF-8 BOM');
        $this->assertTrue(mb_check_encoding($content, 'UTF-8'), $label . ': content is not valid UTF-8');
    }

    /**
     * json_decode() silently drops duplicated keys, so the source is scanned separately.
     */
    #[DataProvider('allLangFilesProvider')]
    public function testLangFileHasNoDuplicatedKeys(string $file): void
    {
        $label = self::label($file);
        $content = self::readFile($file, $label);

        if (json_decode($content) === null) {
            $this->markTestSkipped($label . ': JSON syntax is checked by testLangFileIsValidJson');
        }

        $duplicates = self::findDuplicatedKeys($content);
        $this->assertSame([], $duplicates, $label . ': duplicated keys: ' . implode(', ', $duplicates));
    }

    #[DataProvider('coreLangFilesProvider')]
    public function testCoreLangHeaderIsValid(string $file): void
    {
        $label = self::label($file);
        $data = self::readJson($file, $label);

        $this->assertArrayHasKey('_header', $data, $label . ': no _header section');
        $header = $data['_header'];
        $this->assertIsArray($header, $label . ': _header must be an object');

        $this->assertArrayHasKey('ver', $header, $label . ': no _header.ver');
        $this->assertMatchesRegularExpression(
            '/^v?\d+(\.\d+)*$/',
            (string) $header['ver'],
            $label . ': _header.ver must be like "v1.8.1"'
        );

        foreach (['language', 'original_name'] as $key) {
            $this->assertArrayHasKey($key, $header, $label . ': no _header.' . $key);
            $this->assertIsString($header[$key], $label . ': _header.' . $key . ' must be a string');
            $this->assertNotSame('', trim($header[$key]), $label . ': _header.' . $key . ' is empty');
        }

        $this->assertArrayHasKey('date', $header, $label . ': no _header.date');
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}$/',
            (string) $header['date'],
            $label . ': _header.date must be in YYYY-MM-DD format'
        );

        if (array_key_exists('rtl', $header)) {
            $this->assertContains($header['rtl'], [0, 1], $label . ': _header.rtl must be 0 or 1');
        }
    }

    /**
     * Translations may be incomplete, so only the values present in a translation are checked.
     * Extra (legacy) keys are allowed for the core languages and are not compared with en.json.
     */
    #[DataProvider('coreLangFilesProvider')]
    public function testCoreLangValuesMatchEnglishShape(string $file): void
    {
        $label = self::label($file);
        $reference = self::readJson(MTTINC . 'lang/' . self::REFERENCE_FILE, 'core/en.json');
        unset($reference['_header']);
        $raw = self::readJson($file, $label);
        $data = $raw;
        unset($data['_header']);

        if (count($data) === 0) {
            // Header-only file (e.g. en-rtl.json) contains no translatable strings.
            $this->assertArrayHasKey('_header', $raw, $label . ': file has neither _header nor strings');
            return;
        }

        foreach ($reference as $key => $expected) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $actual = $data[$key];
            $keyLabel = $label . ': key "' . $key . '"';

            if (is_array($expected)) {
                $this->assertIsArray($actual, $keyLabel . ' must be an array');
                $this->assertCount(count($expected), $actual, $keyLabel . ' has unexpected number of items');
                foreach ($actual as $index => $value) {
                    $this->assertIsString($value, $keyLabel . '[' . $index . '] must be a string');
                    $this->assertNotSame('', trim($value), $keyLabel . '[' . $index . '] is empty');
                }
            }
            else {
                $this->assertIsString($actual, $keyLabel . ' must be a string');
                $this->assertNotSame('', trim($actual), $keyLabel . ' is empty');
            }
        }

        $lists = [
            'months_short' => 12,
            'months_long' => 12,
            'months_calendar' => 12,
            'days_min' => 7,
            'days_long' => 7,
        ];
        foreach ($lists as $key => $count) {
            $this->assertArrayHasKey($key, $data, $label . ': no "' . $key . '" list');
            $this->assertCount($count, $data[$key], $label . ': "' . $key . '" must contain ' . $count . ' items');
        }
    }

    /**
     * A header-only file (en-rtl.json) has nothing to compare with en.json,
     * the assertion below just proves that the file is readable and not empty.
     */
    #[DataProvider('coreLangFilesProvider')]
    public function testCoreLangPlaceholdersMatchEnglish(string $file): void
    {
        $label = self::label($file);
        $reference = self::readJson(MTTINC . 'lang/' . self::REFERENCE_FILE, 'core/en.json');
        $data = self::readJson($file, $label);
        $this->assertNotEmpty($data, $label . ': no keys found');
        $this->assertPlaceholdersMatch($reference, $data, $label);
    }

    /**
     * Every extension language directory must contain the English reference file,
     * because Lang::getExtensionLang() merges translations over it.
     */
    #[DataProvider('extensionLangDirsProvider')]
    public function testExtensionLangHasEnglishReferenceWithBundleName(string $langDir): void
    {
        $extension = self::extensionName($langDir);
        $enFile = $langDir . '/' . self::REFERENCE_FILE;
        $this->assertFileExists($enFile, 'ext/' . $extension . ': no ' . self::REFERENCE_FILE);

        $bundleId = $extension;
        $manifest = dirname($langDir) . '/extension.json';
        if (is_file($manifest)) {
            $meta = json_decode(self::readFile($manifest, $manifest), true);
            if (is_array($meta) && isset($meta['bundleId']) && is_string($meta['bundleId'])) {
                $bundleId = $meta['bundleId'];
            }
        }

        $en = self::readJson($enFile, 'ext/' . $extension . '/' . self::REFERENCE_FILE);
        $nameKey = 'ext.' . $bundleId . '.name';
        $this->assertArrayHasKey($nameKey, $en, 'ext/' . $extension . ': no "' . $nameKey . '" in ' . self::REFERENCE_FILE);
        $this->assertNotSame('', trim((string) $en[$nameKey]), 'ext/' . $extension . ': "' . $nameKey . '" is empty');
    }

    /**
     * Differs from the core languages: extension translations must not introduce keys
     * which are missing in the English reference file.
     */
    #[DataProvider('extensionLangFilesProvider')]
    public function testExtensionLangKeysExistInEnglish(string $file): void
    {
        $label = self::label($file);
        if (basename($file) === self::REFERENCE_FILE) {
            $this->assertNotEmpty(self::readJson($file, $label), $label . ': no keys found');
            return;
        }

        $reference = self::readJson(dirname($file) . '/' . self::REFERENCE_FILE, $label);
        $data = self::readJson($file, $label);
        $unknown = array_keys(array_diff_key($data, $reference));
        $this->assertSame(
            [],
            $unknown,
            $label . ': keys are missing in ' . self::REFERENCE_FILE . ': ' . implode(', ', $unknown)
        );
    }

    #[DataProvider('extensionLangFilesProvider')]
    public function testExtensionLangValuesAreNonEmptyStrings(string $file): void
    {
        $label = self::label($file);
        foreach (self::readJson($file, $label) as $key => $value) {
            $this->assertIsString($value, $label . ': value of "' . $key . '" must be a string');
            $this->assertNotSame('', trim($value), $label . ': value of "' . $key . '" is empty');
        }
    }

    #[DataProvider('extensionLangFilesProvider')]
    public function testExtensionLangPlaceholdersMatchEnglish(string $file): void
    {
        $label = self::label($file);
        $reference = self::readJson(dirname($file) . '/' . self::REFERENCE_FILE, $label);
        $data = self::readJson($file, $label);
        $this->assertPlaceholdersMatch($reference, $data, $label);
    }

    /**
     * Guards the scanner itself: a broken scanner would silently pass all files.
     */
    public function testDuplicatedKeysScannerDetectsNestedKeys(): void
    {
        $json = '{"a": {"b": 1, "b": 2}, "c": [{"d": "x", "d": "y"}], "e": "colon: not a key"}';
        $method = new ReflectionMethod(self::class, 'findDuplicatedKeys');

        $this->assertSame(['a.b', 'c[0].d'], $method->invoke(null, $json));
        $this->assertSame(['a'], $method->invoke(null, '{"a": 1, "a": 2}'));
        $this->assertSame([], $method->invoke(null, '{"a": 1, "b": {"a": 2}}'));
    }

    private static function coreLangFiles(): array
    {
        return self::jsonFiles(MTTINC . 'lang');
    }

    private static function extensionLangFiles(): array
    {
        $data = [];
        foreach (self::extensionLangDirs() as $dir) {
            foreach (self::jsonFiles($dir) as $name => $item) {
                $data[self::extensionName($dir) . '/' . $name] = $item;
            }
        }
        return $data;
    }

    private static function extensionLangDirs(): array
    {
        $dirs = glob(self::extDir() . '*/lang', GLOB_ONLYDIR) ?: [];
        sort($dirs);
        return $dirs;
    }

    private static function extensionName(string $langDir): string
    {
        return basename(dirname($langDir));
    }

    private static function extDir(): string
    {
        return defined('MTT_EXT') ? MTT_EXT : MTTPATH . 'ext/';
    }

    /**
     * @return array<string, array{0: string}> provider data with file basename as a key
     */
    private static function jsonFiles(string $dir): array
    {
        $data = [];
        foreach (glob($dir . '/*.json') ?: [] as $file) {
            $data[basename($file)] = [$file];
        }
        return $data;
    }

    private static function label(string $file): string
    {
        $coreDir = MTTINC . 'lang/';
        if (str_starts_with($file, $coreDir)) {
            return 'core/' . basename($file);
        }
        $extDir = self::extDir();
        if (str_starts_with($file, $extDir)) {
            return 'ext/' . substr($file, strlen($extDir));
        }
        return $file;
    }

    private static function readFile(string $file, string $label): string
    {
        $content = is_file($file) ? file_get_contents($file) : false;
        if ($content === false) {
            throw new RuntimeException($label . ': can not read file ' . $file);
        }
        return $content;
    }

    /**
     * @return array<mixed> decoded JSON object
     */
    private static function readJson(string $file, string $label): array
    {
        $content = self::readFile($file, $label);
        try {
            $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        }
        catch (JsonException $e) {
            throw new RuntimeException($label . ': invalid JSON: ' . $e->getMessage(), 0, $e);
        }
        if (!is_array($data)) {
            throw new RuntimeException($label . ': top-level JSON value must be an object');
        }
        return $data;
    }

    private function assertPlaceholdersMatch(array $reference, array $data, string $label): void
    {
        unset($reference['_header'], $data['_header']);
        foreach ($reference as $key => $expected) {
            $actual = $data[$key] ?? null;
            if (!is_string($expected) || !is_string($actual)) {
                continue;
            }
            preg_match_all(self::PLACEHOLDER_PATTERN, $expected, $expectedMatches);
            preg_match_all(self::PLACEHOLDER_PATTERN, $actual, $actualMatches);
            $this->assertSame(
                $expectedMatches[0],
                $actualMatches[0],
                $label . ': placeholders of "' . $key . '" differ from ' . self::REFERENCE_FILE
            );
        }
    }

    /**
     * Scans raw JSON and returns paths of duplicated object keys.
     * json_decode() keeps only the last value of a duplicated key and reports no error.
     *
     * @return string[] dotted paths of duplicated keys
     */
    private static function findDuplicatedKeys(string $json): array
    {
        $length = strlen($json);
        $pos = 0;
        $stack = [];
        $duplicates = [];
        $expectKey = false;
        $pendingPath = '';

        while ($pos < $length) {
            $char = $json[$pos];

            if ($char === '{' || $char === '[') {
                $top = count($stack) - 1;
                if ($top >= 0 && !$stack[$top]['object']) {
                    $path = $stack[$top]['path'] . '[' . $stack[$top]['index'] . ']';
                }
                else {
                    $path = $pendingPath;
                }
                $stack[] = ['object' => $char === '{', 'keys' => [], 'path' => $path, 'index' => 0];
                $expectKey = $char === '{';
                $pendingPath = '';
                ++$pos;
            }
            else if ($char === '}' || $char === ']') {
                array_pop($stack);
                $expectKey = false;
                $pendingPath = '';
                ++$pos;
            }
            else if ($char === ',') {
                $top = count($stack) - 1;
                if ($top >= 0 && $stack[$top]['object']) {
                    $expectKey = true;
                }
                else {
                    $expectKey = false;
                    if ($top >= 0) {
                        ++$stack[$top]['index'];
                    }
                }
                $pendingPath = '';
                ++$pos;
            }
            else if ($char === ':' || $char === ' ' || $char === "\n" || $char === "\r" || $char === "\t") {
                ++$pos;
            }
            else if ($char === '"') {
                [$token, $pos] = self::readJsonStringToken($json, $pos);
                $top = count($stack) - 1;
                if ($expectKey && $top >= 0) {
                    $key = (string) json_decode($token);
                    $path = $stack[$top]['path'] === '' ? $key : $stack[$top]['path'] . '.' . $key;
                    if (in_array($key, $stack[$top]['keys'], true)) {
                        $duplicates[] = $path;
                    }
                    $stack[$top]['keys'][] = $key;
                    $pendingPath = $path;
                }
                $expectKey = false;
            }
            else {
                // number or literal
                while ($pos < $length && strpos(" \t\r\n,]}", $json[$pos]) === false) {
                    ++$pos;
                }
                $expectKey = false;
                $pendingPath = '';
            }
        }

        return $duplicates;
    }

    /**
     * Reads a JSON string token. $pos must point to the opening quote.
     *
     * @return array{0: string, 1: int} raw token and position after the closing quote
     */
    private static function readJsonStringToken(string $json, int $pos): array
    {
        $length = strlen($json);
        $start = $pos;
        ++$pos;
        while ($pos < $length) {
            if ($json[$pos] === '\\') {
                $pos += 2;
                continue;
            }
            if ($json[$pos] === '"') {
                ++$pos;
                break;
            }
            ++$pos;
        }
        return [substr($json, $start, $pos - $start), $pos];
    }
}
