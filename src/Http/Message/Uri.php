<?php

declare(strict_types=1);

namespace Turnout\Http\Message;

use Psr\Http\Message\UriInterface;

/**
 * A PSR-7 URI (RFC 3986): its parts kept apart, the scheme and host in lower case, a scheme's
 * default port left out, and characters not allowed where they are percent-encoded (what is
 * encoded already is left as it is).
 */
final class Uri implements UriInterface
{
    private const array DEFAULT_PORTS = ['http' => 80, 'https' => 443, 'ftp' => 21, 'ws' => 80, 'wss' => 443];

    /** what may stay as it is in a path: unreserved, sub-delims, `:`, `@`, `/`, and `%` starting an encoded byte */
    private const string NOT_IN_PATH = '/(?:[^a-zA-Z0-9_\-.~!$&\'()*+,;=%:@\/]++|%(?![A-Fa-f0-9]{2}))/';

    /** what may stay as it is in a query or a fragment: as in a path, and `?` */
    private const string NOT_IN_QUERY = '/(?:[^a-zA-Z0-9_\-.~!$&\'()*+,;=%:@\/?]++|%(?![A-Fa-f0-9]{2}))/';

    /** what may stay as it is in a user name or a password: unreserved, sub-delims, and `%` starting an encoded byte */
    private const string NOT_IN_USER_INFO = '/(?:[^a-zA-Z0-9_\-.~!$&\'()*+,;=%]++|%(?![A-Fa-f0-9]{2}))/';

    private string $scheme = '';

    private string $userInfo = '';

    private string $host = '';

    private ?int $port = null;

    private string $path = '';

    private string $query = '';

    private string $fragment = '';

    public function __construct(string $uri = '')
    {
        if ($uri === '') {
            return;
        }
        $parts = parse_url($uri);
        if ($parts === false) {
            throw new \InvalidArgumentException("The URI $uri cannot be read");
        }
        $this->scheme = strtolower($parts['scheme'] ?? '');
        $this->userInfo = isset($parts['user']) ? self::encoded($parts['user'], self::NOT_IN_USER_INFO) . (isset($parts['pass']) ? ':' . self::encoded($parts['pass'], self::NOT_IN_USER_INFO) : '') : '';
        $this->host = strtolower($parts['host'] ?? '');
        $this->port = isset($parts['port']) ? $this->portOf($parts['port']) : null;
        $this->path = self::encoded($parts['path'] ?? '', self::NOT_IN_PATH);
        $this->query = self::encoded($parts['query'] ?? '', self::NOT_IN_QUERY);
        $this->fragment = self::encoded($parts['fragment'] ?? '', self::NOT_IN_QUERY);
    }

    public function __toString(): string
    {
        $uri = $this->scheme !== '' ? "$this->scheme:" : '';
        $authority = $this->getAuthority();
        if ($authority !== '' || $this->scheme === 'file') {
            $uri .= "//$authority";
        }
        $path = $this->path;
        if ($authority !== '' && $path !== '' && $path[0] !== '/') {
            // a path after an authority starts with a slash
            $path = "/$path";
        } elseif ($authority === '' && str_starts_with($path, '//')) {
            // without an authority, a path starting with two slashes would be read as one
            $path = '/' . ltrim($path, '/');
        }
        $uri .= $path;
        if ($this->query !== '') {
            $uri .= "?$this->query";
        }
        if ($this->fragment !== '') {
            $uri .= "#$this->fragment";
        }

        return $uri;
    }

    public function getScheme(): string
    {
        return $this->scheme;
    }

    public function getAuthority(): string
    {
        if ($this->host === '') {
            return '';
        }
        $authority = $this->userInfo !== '' ? "$this->userInfo@$this->host" : $this->host;

        return $this->port !== null ? "$authority:$this->port" : $authority;
    }

    public function getUserInfo(): string
    {
        return $this->userInfo;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getPort(): ?int
    {
        return $this->port;
    }

    public function getPath(): string
    {
        // leading slashes as one: a path used without its authority does not name another host
        return str_starts_with($this->path, '//') ? '/' . ltrim($this->path, '/') : $this->path;
    }

    public function getQuery(): string
    {
        return $this->query;
    }

    public function getFragment(): string
    {
        return $this->fragment;
    }

    public function withScheme(string $scheme): UriInterface
    {
        if ($scheme !== '' && preg_match('/^[a-zA-Z][a-zA-Z0-9+\-.]*$/D', $scheme) !== 1) {
            throw new \InvalidArgumentException("A scheme starts with a letter, then letters, digits, +, - or ., \"$scheme\" given");
        }
        $uri = clone $this;
        $uri->scheme = strtolower($scheme);
        // the port given may be the new scheme's default
        $uri->port = $uri->port === null ? null : $uri->portOf($uri->port);

        return $uri;
    }

    public function withUserInfo(string $user, ?string $password = null): UriInterface
    {
        $uri = clone $this;
        $uri->userInfo = $user === '' ? '' : self::encoded($user, self::NOT_IN_USER_INFO) . ($password !== null && $password !== '' ? ':' . self::encoded($password, self::NOT_IN_USER_INFO) : '');

        return $uri;
    }

    public function withHost(string $host): UriInterface
    {
        $uri = clone $this;
        $uri->host = strtolower($host);

        return $uri;
    }

    public function withPort(?int $port): UriInterface
    {
        $uri = clone $this;
        $uri->port = $port === null ? null : $uri->portOf($port);

        return $uri;
    }

    public function withPath(string $path): UriInterface
    {
        $uri = clone $this;
        $uri->path = self::encoded($path, self::NOT_IN_PATH);

        return $uri;
    }

    public function withQuery(string $query): UriInterface
    {
        $uri = clone $this;
        $uri->query = self::encoded($query, self::NOT_IN_QUERY);

        return $uri;
    }

    public function withFragment(string $fragment): UriInterface
    {
        $uri = clone $this;
        $uri->fragment = self::encoded($fragment, self::NOT_IN_QUERY);

        return $uri;
    }

    /** The port, or null when it is the scheme's default. */
    private function portOf(int $port): ?int
    {
        if ($port < 0 || $port > 65535) {
            throw new \InvalidArgumentException("A port is between 0 and 65535, $port given");
        }

        return (self::DEFAULT_PORTS[$this->scheme] ?? null) === $port ? null : $port;
    }

    private static function encoded(string $part, string $notAllowed): string
    {
        return (string) preg_replace_callback($notAllowed, static fn (array $match): string => rawurlencode($match[0]), $part);
    }
}
