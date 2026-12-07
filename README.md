# Turnout

A web framework on Turnout's typed two-track pipelines (`turnout/pipeline`), in the making. The
pipelines themselves (steps, handlers, constructs, PHPStan's checks, a pipeline and a run as
JSON) are the library, `turnout/pipeline`, with its own documentation; this package builds on it.

For now it holds the tooling:

- **`vendor/bin/turnout view [--pipelines pipelines.php] [--port 8070] [--traces var/traces]`**:
  serves the viewer (its build is in `dist/viewer`) on the pipelines a `pipelines.php` returns
  (`return ['Users' => $pipeline, …];`), exported fresh on every request, and on the runs kept in
  a folder, to replay.
- **`vendor/bin/turnout export [--pipelines pipelines.php]`**: prints those pipelines' documents
  (`turnout.pipeline/1`) as JSON, by name.
- **`Turnout\Trace\Traces`**: runs a pipeline as `$pipeline($input)` does, and keeps the run's
  trace (`turnout.trace/1`, from the library's `Recorder`) as a file, one folder per pipeline:

  ```php
  $traces = new Traces('var/traces', Keep::Failures, values: false, most: 200);
  $response = $traces->run('Users', $app, $request, "$request->method $route");
  ```

  `Keep::Every` keeps every run, `Keep::Failures` (the default) the runs where something broke or
  that did not end with a value; at most `most` files per pipeline, the oldest removed first. An
  exception leaving the run is kept, then thrown on.

The viewer is also a project of its own, started on folders of documents wherever they come from.

## Developing it

```sh
composer install              # the library, its types and the PHPStan packages, from beside this folder until published
vendor/bin/phpunit            # runs kept as files, the commands run as an application runs them
vendor/bin/phpstan analyse    # level max
```

`dist/viewer` is the viewer's build, copied in from the viewer repository (`npm run ship` there)
and committed: an application needs no Node.

## License

MIT, see `LICENSE`.
