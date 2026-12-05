<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2022-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

/**
 * Formats dates and times using explicit config and language dependencies.
 */
final class MTTDateTimeFormatter
{
    /** Date-only format from config, e.g. "j M Y". */
    private readonly string $formatDateOnly;
    /** Date format with the configured time suffix, e.g. "j M Y H:i". */
    private readonly string $formatWithTime;
    private readonly bool $showTime;

    private readonly array $monthsLong;
    private readonly array $monthsShort;

    /** @var array<string, string> */
    private array $monthFormatCache = [];

    public function __construct(ConfigDictionary $config, Lang $lang)
    {
        $this->formatDateOnly = (string)$config->get('dateformat');
        $this->showTime = (bool)$config->get('showtime');
        $timeSuffix = (int)$config->get('clock') === 12 ? 'g:i A' : 'H:i';
        $this->formatWithTime = $this->formatDateOnly. ' '. $timeSuffix;
        $this->monthsLong = (array)$lang->get('months_long');
        $this->monthsShort = (array)$lang->get('months_short');
        if (count($this->monthsLong) < 12 || count($this->monthsShort) < 12) {
            throw new InvalidArgumentException(
                "Language month names must contain at least 12 entries (months_long, months_short)"
            );
        }
    }

    /**
     * Build a formatter from the current request config and language.
     */
    public static function fromGlobals(): self
    {
        return new self(Config::getEffectiveConfig(), Lang::instance());
    }

    public function timestampToDatetime(int $timestamp, bool $forceTime = false): string
    {
        $format = ($forceTime || $this->showTime) ? $this->formatWithTime : $this->formatDateOnly;
        return $this->formatTime($format, $timestamp);
    }

    /**
     * Format a date given as separate year/month/day values using language month names.
     */
    public function formatDate3(string $format, int $year, int $month, int $day): string
    {
        $century = (int)(100 * floor($year / 100)); // ...1900, 2000, 2100...
        if ($century === 2000) {
            $shortYear = $year < $century + 10 ? '0'. ($year - $century) : $year - $century;
        }
        else {
            $shortYear = $year;
        }
        return strtr($format, array(
            'Y' => (string)$year,
            'y' => (string)$shortYear,
            'F' => $this->monthsLong[$month - 1],
            'M' => $this->monthsShort[$month - 1],
            'n' => (string)$month,
            'm' => $month < 10 ? '0'. $month : (string)$month,
            'd' => $day < 10 ? '0'. $day : (string)$day,
            'j' => (string)$day,
        ));
    }

    /**
     * Format a timestamp using a PHP date() format with localized month names.
     *
     * PHP's date() always emits English month names for F and M, so those
     * placeholders are replaced ("escaped") with %1 and %2 before calling
     * date(). This keeps date() from inserting English names into the output;
     * afterwards the placeholders are replaced with the localized months_long
     * and months_short values. The numeric month is obtained by prepending
     * "n," to the escaped format and splitting it off the result.
     *
     * Formats without F/M skip the escaping and go straight to date(), which
     * avoids the extra strtr/explode/strtr work in the common case.
     */
    public function formatTime(string $format, int $timestamp = 0): string
    {
        if ($timestamp === 0) {
            $timestamp = time();
        }
        # Fast path: no language month names are needed.
        if (false === strpos($format, 'F') && false === strpos($format, 'M')) {
            return date($format, $timestamp);
        }
        # Escape F/M with placeholders so date() does not emit English month names.
        $newformat = $this->monthFormatCache[$format] ??= strtr($format, array('F'=>'%1', 'M'=>'%2'));
        # n - Numeric representation of a month, without leading zeros
        $adate = explode(',', date('n,'. $newformat, $timestamp), 2);
        $m = (int)$adate[0] - 1; # month index
        return strtr($adate[1], array(
            '%1' => $this->monthsLong[$m],
            '%2' => $this->monthsShort[$m],
        ));
    }
}

class ApiRequest
{
    public $path;
    public $method;
    public $contentType;
    public $jsonBody;

    function __construct() {
        $this->path = self::getApiPath();
        $this->method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
        $this->contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    }

    function decodeJsonBody() {
        $this->jsonBody = json_decode( file_get_contents('php://input'), true, 10, JSON_INVALID_UTF8_SUBSTITUTE );
        if (!is_array($this->jsonBody)) {
            $this->jsonBody = [];
        }
        return $this->jsonBody;
    }

    static function getApiPath(): string
    {
        # _api is always supported, even when URL rewriting is enabled
        $pathFromQuery = null;
        if (isset($_GET['_api']) && is_string($_GET['_api'])) {
            $pathFromQuery = $_GET['_api'];
            if ($pathFromQuery === '' || $pathFromQuery[0] !== '/') {
                $pathFromQuery = '/'. $pathFromQuery;
            }
        }

        if (!MTT_USE_REWRITE) {
            return $pathFromQuery ?? '/';
        }
/*
        $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'], '/');                       # e.g. /var/www/html
        $scriptName = substr($_SERVER['SCRIPT_FILENAME'], strlen($docRoot));    # e.g. /var/www/html/mtt/index.php --> /mtt/index.php
        $uri = url_dir($scriptName). 'api/';                                    # /mtt/api/
*/
        #$uri = get_unsafe_mttinfo('mtt_uri'). 'api/';
        $uri = apiMakeUrl('', null, false);
        $path = $_SERVER['REQUEST_URI'] ?? '';
        if (false !== $p = strpos($path, '?')) {
            $path = substr($path, 0, $p); # remove query string
        }
        if ($path !== '' && 0 === strncmp($path, $uri, strlen($uri))) {
            return substr($path, strlen($uri) -1); # if request have the api prefix when pretty links are enabled
        }
        # fallback. index.php?_api=/... is also supported when URL rewriting is enabled
        if ($pathFromQuery !== null) {
            return $pathFromQuery;
        }
        return $path;
    }
}

class ApiResponse
{
    public $data = null;
    public $contentType = 'application/json';
    public $code = null;

    // deprecated
    function htmlContent(string $content): void
    {
        $this->contentType = 'text/html; charset=utf-8';
        $this->data = $content;
        $this->code = 200;
    }

    // deprecated, use ErrorApiResponse
    function errorJsonContent(string $errorMessage, int $code): void
    {
        $this->data = [
            'ok' => false,
            'error' => htmlspecialchars($errorMessage)
        ];
        $this->code = $code;
    }

    function send(): void
    {
        if (is_null($this->data) && is_null($this->code)) {
            http_response_code(404);
        }
        if (!is_null($this->code)) {
            http_response_code($this->code);
        }
        if ($this->contentType === 'application/json') {
            header('Content-type: application/json; charset=utf-8');
            echo json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES). "\n";
        }
        else {
            header('Content-type: '. $this->contentType);
            echo $this->data;
        }
        $this->notifyDidFinishRequest();
    }

    protected function notifyDidFinishRequest(): void
    {
        try {
            MTTNotificationCenter::postDidFinishRequestNotification();
        }
        catch (Throwable $e) {
            error_log('postDidFinishRequestNotification: '. $e->getMessage());
        }
    }


    /**
     * @deprecated Use send() and return the response to the front controller.
     */
    function exit()
    {
        $this->send();
        exit;
    }
}

class JsonApiResponse extends ApiResponse
{
    function __construct(array $a, int $code = 200)
    {
        $this->code = $code;
        $this->contentType = 'application/json';
        $this->data = $a;
    }
}

class ErrorApiResponse extends JsonApiResponse
{
    function __construct(string $errorMessage, int $code = 500)
    {
        $this->data = [
            'ok' => false,
            'error' => $errorMessage
        ];
        $this->code = $code;
    }

    static function exitWithMessage(string $errorMessage, int $code = 500)
    {
        (new static($errorMessage, $code))->exit();
    }

    static function sendWithMessage(string $errorMessage, int $code = 500): void
    {
        (new static($errorMessage, $code))->send();
    }
}

/**
 * HTTP error that can be converted into an API response.
 */
class HttpException extends RuntimeException
{
    public function __construct(
        private readonly int $status,
        private readonly array|string|null $payload = null,
        private readonly string $contentType = 'application/json'
    ) {
        if (is_string($payload)) {
            parent::__construct(trim($payload));
        }
        else if (is_array($payload) && isset($payload['error']) && is_string($payload['error'])) {
            parent::__construct($payload['error']);
        }
        else {
            parent::__construct();
        }
    }

    public function status(): int
    {
        return $this->status;
    }

    public function toResponse(): ApiResponse
    {
        $response = new ApiResponse();
        $response->code = $this->status;
        $response->contentType = $this->contentType;
        $response->data = $this->payload ?? ['ok' => false, 'error' => $this->getMessage()];
        return $response;
    }
}

/**
 * Thrown when the current user has no access to the requested resource.
 */
class AccessDeniedException extends HttpException
{
    public function __construct(?string $errorMessage = null)
    {
        parent::__construct(403, [
            'ok' => false,
            'total' => 0,
            'list' => [],
            'denied' => 1,
            'error' => $errorMessage ?? __('denied'),
        ]);
    }
}

/**
 * Thrown when the requested resource does not exist.
 */
class NotFoundException extends HttpException
{
    public function __construct(string $errorMessage = '')
    {
        parent::__construct(404, ['ok' => false, 'error' => $errorMessage]);
    }
}

/**
 * Standard access denied response (HTTP 403).
 */
class AccessDeniedApiResponse extends JsonApiResponse
{
    function __construct(?string $errorMessage = null)
    {
        $this->data = [
            'ok' => false,
            'total' => 0,
            'list' => [],
            'denied' => 1,
            'error' => $errorMessage ?? __('denied'),
        ];
        $this->code = 403;
    }

    static function exitWithMessage(?string $errorMessage = null)
    {
        (new static($errorMessage))->exit();
    }
}

/**
 * Streams a file as the response body without loading it into memory.
 */
class FileApiResponse extends ApiResponse
{
    function __construct(
        private readonly string $filePath,
        private readonly string $downloadName
    ) {
        $this->contentType = 'application/xml; charset=utf-8';
        $this->code = 200;
    }

    function send(): void
    {
        $downloadName = str_replace(["\r", "\n"], '', $this->downloadName);

        http_response_code($this->code);
        header('Content-type: '. $this->contentType);
        header('Content-disposition: attachment; filename='. $downloadName);

        $fh = fopen($this->filePath, 'r');
        if (!$fh) {
            http_response_code(500);
            echo "Couldn't open file";
            $this->notifyDidFinishRequest();
            return;
        }

        while (!feof($fh)) {
            echo fgets($fh, 4096);
        }
        fclose($fh);

        $this->notifyDidFinishRequest();
    }
}

abstract class ApiController
{
    protected ApiRequest $req;
    protected ApiResponse $response;
    protected AccessControl $access;
    protected RequestContext $context;

    function __construct(
        ApiRequest $req,
        ApiResponse $response,
        AccessControl $access,
        RequestContext $context
    ) {
        $this->req = $req;
        $this->response = $response;
        $this->access = $access;
        $this->context = $context;
    }

    /**
     * Returns the response object. A controller may replace it with a
     * specialized response (e.g. FileApiResponse).
     */
    public function response(): ApiResponse
    {
        return $this->response;
    }

    /**
     * Resolve an optional /user/{username}/... route parameter and set it as
     * the owner of the requested data.
     *
     * Returns false and sets a 404 response when the user cannot be resolved.
     */
    protected function resolveTargetUser(?string $username, bool $required = false): bool
    {
        $this->context->resetTargetUser();

        $username = trim((string)$username);
        if ($username === '') {
            if ($required) {
                $this->response->errorJsonContent("User not found", 404);
                return false;
            }
            return true;
        }

        $sessionUsername = $this->context->viewerUsername();
        if ($sessionUsername !== null && $username === $sessionUsername) {
            $targetUserId = $this->context->viewerUserId();
        }
        else {
            $targetUserId = (new UserRepo($this->context->db()))->findUserIdByUsername($username);
        }

        if (!$targetUserId || (!$this->context->needAuth() && $targetUserId !== $this->context->viewerUserId())) {
            $this->response->errorJsonContent("User not found", 404);
            return false;
        }

        $this->context->setTargetUser((int)$targetUserId, $username);
        return true;
    }
}



abstract class MTTExtension
{
    const bundleId = ''; //abstract

    function init() {
    }

    /**
     * @param string $ext
     * @return null|array
     */
    public static function extMetaInfo(string $ext): ?array
    {
        $file = MTT_EXT. $ext. '/extension.json';
        if ( file_exists($file)
            && false !== ($json = file_get_contents($file))
            && ($meta = json_decode($json, true))
            && is_array($meta) )
        {
            // check mandatory keys
            if (!isset($meta['bundleId']) || !isset($meta['name']) || !isset($meta['version']) || !isset($meta['description'])) {
                return null;
            }
            if (!is_string($meta['bundleId']) || !is_string($meta['name']) || !is_string($meta['version']) || !is_string($meta['description'])) {
                return null;
            }
            return $meta;
        }
        error_log("$ext/extension.json is missing or invalid");
        return null;
    }

    public static function extApiActionUrl(string $action, ?array $params = null): string
    {
        $url = apiMakeUrl('ext/'. static::bundleId. "/$action", $params);
        return $url;
    }

    public static function getFileVer(string $filename): string
    {
        return (string)get_filever('ext', $filename, static::bundleId);
    }

    public static function getFileUri(string $filename, bool $versioned = true): string
    {
        $version = ($versioned) ? '?v='. htmlspecialchars(static::getFileVer($filename)) : '';
        return get_mttinfo('mtt_uri'). htmlspecialchars('ext/'. static::bundleId. '/'. $filename) . $version;
    }

}

interface MTTHttpApiExtender
{
    function extendHttpApi(): array;
}

interface MTTControlPanelHttpApiExtender
{
    static function extendControlPanelHttpApi(): array;
}

interface MTTExtensionSettingsInterface
{
    function settingsPage(): string;
    function settingsPageType(): int;
    function saveSettings(array $array, ?string &$outMesssage): bool;
}

class MTTExtensionLoaderException extends Exception {}

class MTTExtensionLoader
{
    private static $exts = [];
    private static bool $configured = false;

    /**
     * Read configured extensions and create their instances once per process.
     * Then call initLoaded() on every app request.
     */
    public static function loadConfigured(): void
    {
        if (self::$configured) {
            return;
        }
        self::$configured = true;

        $extensions = Config::getConfig()->getList('extensions');
        if (!$extensions) {
            return;
        }

        foreach ($extensions as $ext) {
            if (!is_string($ext)) {
                continue;
            }
            try {
                self::loadInstance($ext);
            }
            catch (Throwable $e) {
                if (MTT_DEBUG) {
                    throw $e;
                }
                error_log("Error while loading extension '$ext': ". $e->getMessage());
            }
        }
    }

    /**
     * Initialize loaded extensions for the current request.
     */
    public static function initLoaded(): void
    {
        foreach (self::$exts as $ext => $instance) {
            try {
                Lang::instance()->loadExtensionLang($ext);
                $instance->init();
            }
            catch (Throwable $e) {
                if (MTT_DEBUG) {
                    throw $e;
                }
                error_log("Error while initializing extension '$ext': ". $e->getMessage());
            }
        }
    }

    /**
     * Backward-compatible single-extension loader.
     * The main request flow uses loadConfigured() + initLoaded().
     */
    public static function loadExtension(string $ext): bool
    {
        if (!self::loadInstance($ext)) {
            return false;
        }
        Lang::instance()->loadExtensionLang($ext);
        self::$exts[$ext]->init();
        return true;
    }

    /**
     * Load one extension instance without calling init().
     *
     * @throws Exception
     */
    private static function loadInstance(string $ext): bool
    {
        if (isset(self::$exts[$ext])) {
            return true;
        }

        $loader = MTT_EXT. $ext. '/loader.php';
        if (!file_exists($loader)) {
            error_log("Failed to init extension '$ext': no loader.php");
            return false;
        }

        require_once(MTT_EXT. $ext. '/loader.php');
        $extNormalized = str_replace('-', '_', $ext);
        $instanceFunc = 'mtt_ext_'. $extNormalized. '_instance';

        if (!function_exists($instanceFunc)) {
            throw new MTTExtensionLoaderException("Failed to init extension '$ext': no '$instanceFunc' function");
        }

        $instance = $instanceFunc();
        if ( ! ($instance instanceof MTTExtension) ) {
            throw new MTTExtensionLoaderException("Failed to init extension '$ext': incompatible instance");
        }

        $className = get_class($instance);
        if (!defined("$className::bundleId")) {
            throw new MTTExtensionLoaderException("Failed to load extension '$ext': missing required class constants (bundleId)");
        }
        if ($instance::bundleId != $ext) {
            throw new MTTExtensionLoaderException("Failed to load extension '$ext': bundleId does not conforms to extension dir");
        }

        self::$exts[$ext] = $instance;
        return true;
    }

    /**
     * @return MTTExtension[]
     */
    public static function loadedExtensions(): array
    {
        $a = [];
        foreach (self::$exts as $ext => $instance) {
            $a[] = $instance;
        }
        return $a;
    }

    /**
     * @return array<string, array>
     */
    public static function bundles(): array
    {
        $lang = Lang::instance();
        $a = [];
        $files = array_diff(scandir(MTT_EXT) ?: [], ['.', '..']);
        foreach ($files as $ext) {
            if ( !is_dir(MTT_EXT. $ext)
                || !file_exists(MTT_EXT. $ext. '/loader.php') ) {
                continue;
            }

            $meta = MTTExtension::extMetaInfo($ext);
            if (!$meta) {
                continue;
            }

            if ( $lang->langCode() != 'en'
                && null !== ($translation = $lang->getExtensionLang($ext))
                && null !== ($locName = $translation['ext.'.$ext.'.name'] ?? null) ) {
                $meta['name'] = $locName;
            }
            $a[$ext] = $meta;
        }
        return $a;
    }

    /**
     * @param array $meta
     * @return bool
     */
    public static function isBundleCompatible(array $meta): bool
    {
        $cpt = $meta['compatibility'] ?? '';
        if ($cpt === '' || !is_string($cpt) || strpos($cpt, ' - ') === false)
            return false;
        list($vmin, $vmax) = explode(' - ', $cpt, 2);

        if (version_compare(MTTVersion::VERSION, trim($vmin)) < 0)
            return false;
        if (version_compare(MTTVersion::VERSION, trim($vmax)) > 0)
            return false;
        return true;
    }

    public static function extensionInstance(string $ext): ?MTTExtension
    {
        return self::$exts[$ext] ?? null;
    }

    public static function isLoaded(string $ext): bool
    {
        return isset(self::$exts[$ext]);
    }
}
