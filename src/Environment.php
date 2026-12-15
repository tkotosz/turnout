<?php

declare(strict_types=1);

namespace Turnout;

use Symfony\Component\Dotenv\Dotenv;

/**
 * Where an application runs: `APP_ENV` (`dev`, `test`, `prod`), and the variables of its
 * environment. The kernel reads it at boot and puts it in the container, so `config/services.php`
 * sets services by it (a factory: `fn (Container $c) => …$c->get(Environment::class)…`).
 *
 * A project with a `.env` file has its files read first (symfony/dotenv, in Symfony's order:
 * `.env`, `.env.local`, `.env.$APP_ENV`, `.env.$APP_ENV.local`); a variable the real environment
 * has always wins. With no `APP_ENV` anywhere: `prod`, so what is kept or shown only in
 * development stays off until asked for.
 *
 * Read again in the same process (a test booting the kernel after another), the files are read
 * as if for the first time: a value an earlier read put is taken back, and one set since (a
 * test's `$_SERVER['X'] = …`, a `putenv()`) is the real environment's, so it wins.
 */
final class Environment
{
    public const string DEVELOPMENT = 'dev';

    public const string TEST = 'test';

    public const string PRODUCTION = 'prod';

    /**
     * What the last read put in `$_SERVER` and `$_ENV`, by name, as it put it: a value still the
     * same is the files', one changed since is the process's own.
     *
     * @var array<string, ?string>
     */
    private static array $loaded = [];

    public function __construct(public readonly string $name = self::PRODUCTION)
    {
    }

    /** The environment of a project: its `.env` files read, when it has them, then `APP_ENV`. */
    public static function of(string $root): self
    {
        $file = rtrim($root, '/') . '/.env';
        if (is_file($file)) {
            self::forgetLoaded();
            // the real environment wins, also where PHP gives it in getenv() only (its built-in
            // server): symfony/dotenv looks in $_SERVER and $_ENV
            foreach (getenv() as $name => $value) {
                $_SERVER[$name] ??= $value;
            }
            new Dotenv()->loadEnv($file, 'APP_ENV', self::PRODUCTION);
            self::rememberLoaded();
        }
        $name = self::read('APP_ENV');

        return new self($name === null || $name === '' ? self::PRODUCTION : $name);
    }

    public function isDevelopment(): bool
    {
        return $this->name === self::DEVELOPMENT;
    }

    public function isProduction(): bool
    {
        return $this->name === self::PRODUCTION;
    }

    /** A variable of the environment (a `.env` file's too), or the default when it has none. */
    public function variable(string $name, ?string $default = null): ?string
    {
        return self::read($name) ?? $default;
    }

    /**
     * What an earlier read put taken back, so this one decides again; what was set since (another
     * value now) left as the real environment's. Either way off symfony/dotenv's list
     * (`SYMFONY_DOTENV_VARS`): on it, a value would be overwritten as one it put.
     */
    private static function forgetLoaded(): void
    {
        foreach (self::$loaded as $name => $value) {
            if (($_SERVER[$name] ?? null) === $value) {
                unset($_SERVER[$name], $_ENV[$name]);
            }
        }
        unset($_SERVER['SYMFONY_DOTENV_VARS'], $_ENV['SYMFONY_DOTENV_VARS']);
        self::$loaded = [];
    }

    /**
     * What this read put, remembered as it put it: the names on symfony/dotenv's list, which it
     * writes when it puts any (none, and there is no list).
     */
    private static function rememberLoaded(): void
    {
        $list = $_SERVER['SYMFONY_DOTENV_VARS'] ?? null;
        foreach (is_string($list) ? explode(',', $list) : [] as $name) {
            self::$loaded[$name] = self::read($name);
        }
    }

    private static function read(string $name): ?string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        return is_string($value) ? $value : null;
    }
}
