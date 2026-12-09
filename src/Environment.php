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
 */
final readonly class Environment
{
    public const string DEVELOPMENT = 'dev';

    public const string TEST = 'test';

    public const string PRODUCTION = 'prod';

    public function __construct(public string $name = self::PRODUCTION)
    {
    }

    /** The environment of a project: its `.env` files read, when it has them, then `APP_ENV`. */
    public static function of(string $root): self
    {
        $file = rtrim($root, '/') . '/.env';
        if (is_file($file)) {
            // the real environment wins, also where PHP gives it in getenv() only (its built-in
            // server): symfony/dotenv looks in $_SERVER and $_ENV
            foreach (getenv() as $name => $value) {
                $_SERVER[$name] ??= $value;
            }
            new Dotenv()->loadEnv($file, 'APP_ENV', self::PRODUCTION);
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

    private static function read(string $name): ?string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        return is_string($value) ? $value : null;
    }
}
