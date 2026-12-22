<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class App extends BaseConfig
{
    /**
     * --------------------------------------------------------------------------
     * Base Site URL
     * --------------------------------------------------------------------------
     *
     * URL to your CodeIgniter root. Typically, this will be your base URL,
     * WITH a trailing slash:
     *
     * E.g., http://example.com/
     */
    public string $baseURL = 'http://localhost:8080/';

    /**
     * Allowed Hostnames in the Site URL other than the hostname in the baseURL.
     * If you want to accept multiple Hostnames, set this.
     *
     * E.g.,
     * When your site URL ($baseURL) is 'http://example.com/', and your site
     * also accepts 'http://media.example.com/' and 'http://accounts.example.com/':
     *     ['media.example.com', 'accounts.example.com']
     *
     * @var list<string>
     */
    public array $allowedHostnames = [];

    public function __construct()
    {
        parent::__construct();

        // Zona waktu per satker (modul Pengaturan Satker): file cache turunan
        // dari institution_settings.timezone, ditulis controller saat disimpan.
        // File tidak ada / nilai tidak valid = nilai di atas dipertahankan
        // (override .env app.appTimezone bila ter-set, jika tidak default kelas).
        $cachedTimezone = $this->readTimezoneCache();
        if ($cachedTimezone !== null) {
            $this->appTimezone = $cachedTimezone;
        }

        // Deteksi host dari request HANYA selama wizard instalasi pertama
        // berjalan, yaitu saat app.baseURL belum ter-set sama sekali di
        // .env/environment. Begitu wizard menulis .env (app.baseURL eksplisit),
        // deteksi ini mati total dan domain terkunci per satker — tidak ada
        // permukaan host-header injection setelah terpasang. Ini membuat
        // deploy bersih di shared hosting mana pun (termasuk cPanel)
        // langsung berada di domain kedatangan, tanpa redirect ke localhost
        // dan tanpa hardcode domain di kode.
        if ($this->envValueSet('baseURL') || PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg') {
            return;
        }

        $detected = $this->detectBaseURL();
        if ($detected !== null) {
            $this->baseURL          = $detected['url'];
            $this->allowedHostnames = [$detected['host']];
        }
    }

    /**
     * Baca cache zona waktu per satker: writable/cache/app_timezone.php
     * (berisi `return '<IANA identifier>';`). Hanya identifier IANA valid yang
     * diterima; file hilang/rusak = null (pertahankan nilai .env/default).
     */
    private function readTimezoneCache(): ?string
    {
        $base = defined('WRITEPATH')
            ? rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR
            : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'writable' . DIRECTORY_SEPARATOR;
        $file = $base . 'cache' . DIRECTORY_SEPARATOR . 'app_timezone.php';

        if (! is_file($file)) {
            return null;
        }

        try {
            $tz = include $file;
        } catch (\Throwable) {
            return null;
        }

        if (! is_string($tz) || $tz === '' || ! in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            return null;
        }

        return $tz;
    }

    /**
     * Apakah nilai env untuk properti config ini benar-benar ter-set
     * (di $_ENV/$_SERVER/getenv), dengan nama kunci yang sama seperti
     * yang dibaca BaseConfig::getEnvValue() untuk Config\App.
     */
    private function envValueSet(string $property): bool
    {
        $shortPrefix        = 'app';
        $prefix             = 'Config\\App';
        $underscoreProperty = str_replace('.', '_', $property);

        $keys = [
            "{$shortPrefix}.{$property}",
            "{$shortPrefix}_{$underscoreProperty}",
            "{$prefix}.{$property}",
            "{$prefix}_{$underscoreProperty}",
        ];

        foreach ($keys as $key) {
            if (array_key_exists($key, $_ENV) || array_key_exists($key, $_SERVER)) {
                return true;
            }
            if (getenv($key) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Bangun baseURL dari HTTP_HOST request saat ini.
     *
     * @return array{url:string,host:string}|null host tanpa port bila valid
     */
    private function detectBaseURL(): ?array
    {
        $rawHost = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($rawHost === '') {
            return null;
        }

        $host = strtolower(trim($rawHost));
        $port = null;

        // Host berkurung = IPv6 literal, mis. [::1]:8080
        if (str_starts_with($host, '[')) {
            $end = strpos($host, ']');
            if ($end === false) {
                return null;
            }
            $hostOnly = substr($host, 1, $end - 1);
            $rest     = substr($host, $end + 1);
            if ($rest !== '') {
                if (! preg_match('/^:(\d{1,5})$/', $rest, $m)) {
                    return null;
                }
                $port = (int) $m[1];
            }
            if (filter_var($hostOnly, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                return null;
            }
            $hostForUrl = '[' . $hostOnly . ']';
        } else {
            if (str_contains($host, ':')) {
                [$hostOnly, $portStr] = explode(':', $host, 2);
                if (! preg_match('/^\d{1,5}$/', $portStr)) {
                    return null;
                }
                $port = (int) $portStr;
            } else {
                $hostOnly = $host;
            }
            $hostOnly = rtrim($hostOnly, '.');
            // Hostname valid atau IPv4 literal; tolak karakter lain
            // (termasuk '/', '@', '_', spasi) agar tidak bisa disuntik.
            $isIpv4 = filter_var($hostOnly, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
            $isName = preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/', $hostOnly) === 1;
            if (! $isIpv4 && ! $isName) {
                return null;
            }
            $hostForUrl = $hostOnly;
        }

        if ($port !== null && ($port < 1 || $port > 65535)) {
            return null;
        }

        $httpsFlag = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        $isHttps   = ($httpsFlag !== '' && $httpsFlag !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
        $scheme = $isHttps ? 'https' : 'http';

        // Port standar tidak ditulis; port non-standar dipertahankan.
        $portSuffix = '';
        if ($port !== null && ! ($scheme === 'http' && $port === 80) && ! ($scheme === 'https' && $port === 443)) {
            $portSuffix = ':' . $port;
        }

        // Path aplikasi dari SCRIPT_NAME. Ekuivalensi pola docroot:
        //   docroot -> public/                 SCRIPT_NAME=/index.php      -> '/'
        //   docroot -> root proyek + root .htaccess
        //                                        SCRIPT_NAME=/public/index.php -> '/'
        //   aplikasi di subfolder + docroot public/  /satker/index.php     -> '/satker/'
        //   subfolder + docroot root proyek    /satker/public/index.php   -> '/satker/'
        // Tanpa normalisasi ini, pola root akan terkunci ke baseURL berisi
        // '/public/' di .env hasil wizard dan semua site_url() ikut /public.
        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $path       = '';
        if ($scriptName !== '') {
            $dir = dirname(str_replace('\\', '/', $scriptName));
            if ($dir !== '' && $dir !== '/' && $dir !== '.') {
                $dir  = '/' . trim($dir, '/');
                $path = (str_ends_with($dir, '/public') ? substr($dir, 0, -strlen('/public')) : $dir) . '/';
                if ($path === '//') {
                    $path = '/';
                }
                if (substr($path, 0, 2) === '//') {
                    $path = substr($path, 1);
                }
            }
        }

        return [
            'url'  => $scheme . '://' . $hostForUrl . $portSuffix . $path,
            'host' => $hostForUrl,
        ];
    }

    /**
     * --------------------------------------------------------------------------
     * Index File
     * --------------------------------------------------------------------------
     *
     * Typically, this will be your `index.php` file, unless you've renamed it to
     * something else. If you have configured your web server to remove this file
     * from your site URIs, set this variable to an empty string.
     */
    public string $indexPage = '';

    /**
     * --------------------------------------------------------------------------
     * URI PROTOCOL
     * --------------------------------------------------------------------------
     *
     * This item determines which server global should be used to retrieve the
     * URI string. The default setting of 'REQUEST_URI' works for most servers.
     * If your links do not seem to work, try one of the other delicious flavors:
     *
     *  'REQUEST_URI': Uses $_SERVER['REQUEST_URI']
     * 'QUERY_STRING': Uses $_SERVER['QUERY_STRING']
     *    'PATH_INFO': Uses $_SERVER['PATH_INFO']
     *
     * WARNING: PATH_INFO is usually URL-decoded by the web server before PHP
     * receives it. CodeIgniter treats any remaining percent signs as literal.
     */
    public string $uriProtocol = 'REQUEST_URI';

    /*
    |--------------------------------------------------------------------------
    | Allowed URL Characters
    |--------------------------------------------------------------------------
    |
    | This lets you specify which characters are permitted within your URLs.
    | When someone tries to submit a URL with disallowed characters they will
    | get a warning message.
    |
    | As a security measure you are STRONGLY encouraged to restrict URLs to
    | as few characters as possible.
    |
    | By default, only these are allowed: `a-z 0-9~%.:_-`
    |
    | Set an empty string to allow all characters -- but only if you are insane.
    |
    | The configured value is actually a regular expression character group
    | and it will be used as: '/\A[<permittedURIChars>]+\z/iu'
    |
    | DO NOT CHANGE THIS UNLESS YOU FULLY UNDERSTAND THE REPERCUSSIONS!!
    |
    */
    public string $permittedURIChars = 'a-z 0-9~%.:_\-';

    /**
     * --------------------------------------------------------------------------
     * Default Locale
     * --------------------------------------------------------------------------
     *
     * The Locale roughly represents the language and location that your visitor
     * is viewing the site from. It affects the language strings and other
     * strings (like currency markers, numbers, etc), that your program
     * should run under for this request.
     */
    public string $defaultLocale = 'en';

    /**
     * --------------------------------------------------------------------------
     * Negotiate Locale
     * --------------------------------------------------------------------------
     *
     * If true, the current Request object will automatically determine the
     * language to use based on the value of the Accept-Language header.
     *
     * If false, no automatic detection will be performed.
     */
    public bool $negotiateLocale = false;

    /**
     * --------------------------------------------------------------------------
     * Supported Locales
     * --------------------------------------------------------------------------
     *
     * If $negotiateLocale is true, this array lists the locales supported
     * by the application in descending order of priority. If no match is
     * found, the first locale will be used.
     *
     * IncomingRequest::setLocale() also uses this list.
     *
     * @var list<string>
     */
    public array $supportedLocales = ['en'];

    /**
     * --------------------------------------------------------------------------
     * Application Timezone
     * --------------------------------------------------------------------------
     *
     * The default timezone that will be used in your application to display
     * dates with the date helper, and can be retrieved through app_timezone()
     *
     * @see https://www.php.net/manual/en/timezones.php for list of timezones
     *      supported by PHP.
     */
    public string $appTimezone = 'Asia/Makassar';

    /**
     * --------------------------------------------------------------------------
     * Default Character Set
     * --------------------------------------------------------------------------
     *
     * This determines which character set is used by default in various methods
     * that require a character set to be provided.
     *
     * @see http://php.net/htmlspecialchars for a list of supported charsets.
     */
    public string $charset = 'UTF-8';

    /**
     * --------------------------------------------------------------------------
     * Force Global Secure Requests
     * --------------------------------------------------------------------------
     *
     * If true, this will force every request made to this application to be
     * made via a secure connection (HTTPS). If the incoming request is not
     * secure, the user will be redirected to a secure version of the page
     * and the HTTP Strict Transport Security (HSTS) header will be set.
     */
    public bool $forceGlobalSecureRequests = false;

    /**
     * --------------------------------------------------------------------------
     * Reverse Proxy IPs
     * --------------------------------------------------------------------------
     *
     * If your server is behind a reverse proxy, you must whitelist the proxy
     * IP addresses from which CodeIgniter should trust headers such as
     * X-Forwarded-For or Client-IP in order to properly identify
     * the visitor's IP address.
     *
     * You need to set a proxy IP address or IP address with subnets and
     * the HTTP header for the client IP address.
     *
     * Here are some examples:
     *     [
     *         '10.0.1.200'     => 'X-Forwarded-For',
     *         '192.168.5.0/24' => 'X-Real-IP',
     *     ]
     *
     * @var array<string, string>
     */
    public array $proxyIPs = [];

    /**
     * --------------------------------------------------------------------------
     * Content Security Policy
     * --------------------------------------------------------------------------
     *
     * Enables the Response's Content Secure Policy to restrict the sources that
     * can be used for images, scripts, CSS files, audio, video, etc. If enabled,
     * the Response object will populate default values for the policy from the
     * `ContentSecurityPolicy.php` file. Controllers can always add to those
     * restrictions at run time.
     *
     * For a better understanding of CSP, see these documents:
     *
     * @see http://www.html5rocks.com/en/tutorials/security/content-security-policy/
     * @see http://www.w3.org/TR/CSP/
     */
    public bool $CSPEnabled = false;
}
