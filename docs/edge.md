# Around the application

Some things are about every response, a 404 included, rather than one route's flow. The `Handler`
does them around the application's pipeline, and the project names them in
`config/services.php`, so nothing is hidden.

## A response the client has already

A `GET` or `HEAD` answered 200 with an `ETag` (`$respond->cached(...)`, see
[Responses](responses.md)) becomes 304 Not Modified, with no body, when the request's
`If-None-Match` names that `ETag` (compared weakly: `W/"x"` and `"x"` are the same). The
application runs as always; only the bytes sent are saved. A response without an `ETag` is left
as it is. `NotModified` is also a PSR-15 middleware, for a PSR-15 stack of another framework.

## Cross-origin requests (CORS)

A browser lets a page call an API of another origin only when the API says it may. `Cors` says
which origins, methods and headers:

```{code-block} php
// config/services.php
Cors::class => static fn (): Cors => new Cors(
    ['https://app.example.com'],     // or '*': any origin
    credentials: true,               // cookies sent and read: the origin is then named, never *
    exposed: ['ETag'],               // response headers a page may read
),
```

- **A preflight** (`OPTIONS` with `Origin` and `Access-Control-Request-Method`) is answered 204
  with the methods and headers allowed, without running the application (and without a trace).
- **Every other response** to an allowed origin gets `Access-Control-Allow-Origin`, and
  `Vary: Origin`. An origin not allowed gets no CORS header: the browser keeps the response from
  the page.
- `Cors` is also a PSR-15 middleware, for a PSR-15 stack of another framework.

CORS is not a security boundary for the API: it protects users' browsers. A request that changes
something from another site is refused by `SameOrigin` (see [Authentication](authentication.md)).

## The client's address

Behind a proxy (a load balancer, a CDN) the connection comes from the proxy, which names the
client in `X-Forwarded-For`. `ClientIp` believes that header only from a proxy the application
trusts, so a client cannot name itself someone else:

```{code-block} php
// config/services.php
ClientIp::class => static fn (): ClientIp => new ClientIp(['10.0.0.0/8', '2001:db8::/32']),
```

A step that needs the address (to limit attempts, to log) takes `ClientIp` in its constructor:
`$this->clientIp->of($request)`. It gives the connection's address, or, behind trusted proxies,
the last address of `X-Forwarded-For` that is not one of them.
