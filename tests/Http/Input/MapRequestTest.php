<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Input;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Turnout\Http\Auth\Authenticated;
use Turnout\Http\Input\Fields;
use Turnout\Http\Input\InvalidInput;
use Turnout\Http\Input\MapRequest;
use Turnout\Http\Input\UnreadableBody;
use Turnout\Http\Routing\Matched;

/** A request is read into an object: route, query and body by name, each checked against its type. */
final class MapRequestTest extends TestCase
{
    public function testTheRouteTheQueryAndAJsonBodyAreMappedOntoTheConstructor(): void
    {
        $request = self::json(
            '{"email": "ada@example.com", "password": "s3cret", "age": 36, '
            . '"rows": [{"name": "tea", "quantity": 2}], "extra": true}',
            '?notify=1',
        );

        $signUp = MapRequest::to(SignUp::class)(new Matched($request, 'POST /teams/{team:int}/users', ['team' => 7]));

        self::assertEquals(new SignUp(7, 'ada@example.com', 's3cret', 36, [new Row('tea', 2)], true), $signUp);
    }

    public function testAnAuthenticatedRequestIsMappedWithItsRouteParameters(): void
    {
        $request = self::json('{"email": "a@b", "password": "x", "age": 20}');

        $signUp = MapRequest::to(SignUp::class)(
            Authenticated::as('ada', new Matched($request, 'POST /teams/{team:int}/users', ['team' => 7])),
        );

        self::assertEquals(new SignUp(7, 'a@b', 'x', 20), $signUp);
    }

    public function testAFormIsMappedWithItsTextReadAsTheTypesAsk(): void
    {
        $request = self::request(
            'team=3&email=ada%40example.com&password=x&age=36&rows%5B0%5D%5Bname%5D=tea',
            'application/x-www-form-urlencoded',
        );

        self::assertEquals(
            new SignUp(3, 'ada@example.com', 'x', 36, [new Row('tea')]),
            MapRequest::to(SignUp::class)($request),
        );
    }

    public function testABodyTheServerParsedIsMapped(): void
    {
        $request = self::request('', '')
            ->withParsedBody(['team' => '3', 'email' => 'a@b', 'password' => 'x', 'age' => '20']);

        self::assertEquals(new SignUp(3, 'a@b', 'x', 20), MapRequest::to(SignUp::class)($request));
    }

    public function testAJsonBodyIsReadThoughTheServerGaveTheEmptyPostAsItsParsedBody(): void
    {
        // as a request built from PHP's globals is: $_POST, empty for a JSON body, as its parsed body
        $request = self::json('{"team": 3, "email": "a@b", "password": "x", "age": 20}')->withParsedBody([]);

        $signUp = MapRequest::to(SignUp::class)($request);
        self::assertInstanceOf(SignUp::class, $signUp);
        self::assertSame(['a@b', 20], [$signUp->email, $signUp->age]);
    }

    public function testAnEmptyFormIsTheFormTheServerParsed(): void
    {
        $invalid = MapRequest::to(SignUp::class)(
            self::request('', 'application/x-www-form-urlencoded')->withParsedBody([]),
        );

        self::assertInstanceOf(InvalidInput::class, $invalid);
    }

    public function testEveryProblemIsListedByThePathOfItsFieldWithoutTheValueSent(): void
    {
        $request = self::json(
            '{"email": "", "password": 12345, "age": 200, "rows": [{"name": "tea"}, {"name": "", "quantity": 0}]}',
        );

        $invalid = MapRequest::to(SignUp::class)(new Matched($request, 'POST /teams/{team:int}/users', ['team' => 7]));

        self::assertInstanceOf(InvalidInput::class, $invalid);
        self::assertSame(['email', 'password', 'age', 'rows.1.name', 'rows.1.quantity'], array_keys($invalid->errors));
        self::assertSame('The value given is not a valid non-empty string.', $invalid->errors['email']);
        self::assertStringNotContainsString('12345', implode(' ', $invalid->errors));
    }

    public function testAMissingFieldIsSaidToBeMissing(): void
    {
        $invalid = MapRequest::to(SignUp::class)(self::json('{"team": 1, "email": "a@b", "age": 3}'));

        self::assertInstanceOf(InvalidInput::class, $invalid);
        self::assertSame(['password' => 'Value *missing* is not a valid string.'], $invalid->errors);
    }

    public function testAFieldSentInTwoPlacesIsAProblem(): void
    {
        $invalid = MapRequest::to(SignUp::class)(new Matched(
            self::json('{"team": 9, "email": "a@b", "password": "x", "age": 3}'),
            'r',
            ['team' => 7],
        ));

        self::assertInstanceOf(InvalidInput::class, $invalid);
        self::assertSame(['team'], array_keys($invalid->errors));
    }

    public function testAListBodyIsReadBesideTheRouteWhenTheClassTakesTheWholeBody(): void
    {
        $request = self::json('[{"name": "tea", "quantity": 2}, {"name": "milk"}]');

        $rows = MapRequest::to(NewRows::class)(self::orderSeven($request));

        self::assertEquals(new NewRows(7, [new Row('tea', 2), new Row('milk')]), $rows);
    }

    public function testAProblemOfARowIsByItsRow(): void
    {
        $request = self::json('[{"name": "tea"}, {"name": "milk", "quantity": 0}]');

        $invalid = MapRequest::to(NewRows::class)(self::orderSeven($request));

        self::assertEquals(
            new InvalidInput(['1.quantity' => 'The value given is not a valid positive integer.']),
            $invalid,
        );
    }

    public function testAnObjectWhereTheListIsTakenIsAProblemNotAList(): void
    {
        $request = self::json('{"name": "tea"}');

        $invalid = MapRequest::to(NewRows::class)(self::orderSeven($request));

        self::assertInstanceOf(InvalidInput::class, $invalid);
    }

    public function testAScalarIsUnreadableForAClassTakingTheWholeBodyToo(): void
    {
        $unreadable = MapRequest::to(NewRows::class)(self::json('"text"'));

        self::assertEquals(new UnreadableBody('the body is JSON, but not an object'), $unreadable);
    }

    public function testABodyThatCannotBeReadIsUnreadable(): void
    {
        $map = MapRequest::to(SignUp::class);
        $reasons = [];
        $requests = [
            self::json('{"email": '),
            self::json('[1, 2]'),
            self::json('"text"'),
            self::request('<xml/>', 'application/xml'),
            self::request('hello', ''),
        ];
        foreach ($requests as $request) {
            $unreadable = $map($request);
            self::assertInstanceOf(UnreadableBody::class, $unreadable);
            $reasons[] = $unreadable->reason;
        }

        // PHP's own words for what is wrong (8.6 adds where: "near location 1:11")
        self::assertStringStartsWith('the body is not JSON: Syntax error', $reasons[0]);
        self::assertSame([
            'the body is JSON, but not an object',
            'the body is JSON, but not an object',
            'a body of type application/xml: send JSON (application/json) or a form',
            'a body with no Content-Type: send JSON (application/json) or a form',
        ], array_slice($reasons, 1));
    }

    public function testABodyTooLongIsUnreadable(): void
    {
        $unreadable = MapRequest::to(SignUp::class)(self::json('"' . str_repeat('a', Fields::MOST) . '"'));

        self::assertInstanceOf(UnreadableBody::class, $unreadable);
        self::assertSame('the body is longer than 1048576 bytes', $unreadable->reason);
    }

    public function testAJsonTypeWithAParameterOrASuffixIsJson(): void
    {
        $body = '{"team": 1, "email": "a@b", "password": "x", "age": 3}';

        self::assertInstanceOf(
            SignUp::class,
            MapRequest::to(SignUp::class)(self::request($body, 'application/json; charset=utf-8')),
        );
        self::assertInstanceOf(
            SignUp::class,
            MapRequest::to(SignUp::class)(self::request($body, 'application/vnd.api+json')),
        );
    }

    public function testItSaysWhatItGivesAndHasATitle(): void
    {
        $map = MapRequest::to(SignUp::class);

        self::assertSame(SignUp::class . '|' . InvalidInput::class . '|' . UnreadableBody::class, $map->outputType());
        self::assertSame('Read SignUp', (string) $map);
    }

    /** @return Matched<array{order: int}> */
    private static function orderSeven(ServerRequestInterface $request): Matched
    {
        return new Matched($request, 'POST /orders/{order:int}/rows', ['order' => 7]);
    }

    private static function json(string $body, string $query = ''): ServerRequestInterface
    {
        return self::request($body, 'application/json', $query);
    }

    private static function request(string $body, string $type, string $query = ''): ServerRequestInterface
    {
        $factory = new Psr17Factory();
        $request = $factory->createServerRequest('POST', '/teams/7/users' . $query)
            ->withBody($factory->createStream($body));
        parse_str(ltrim($query, '?'), $params);

        return ($type === '' ? $request : $request->withHeader('Content-Type', $type))->withQueryParams($params);
    }

    public function testAListFieldFromTheBodyIsNoListBody(): void
    {
        self::assertEquals(
            new UnreadableBody('the body is JSON, but not an object'),
            MapRequest::to(Tags::class)(self::json('["a", "b"]')),
        );
        self::assertEquals(new Tags(['a', 'b']), MapRequest::to(Tags::class)(self::json('{"tags": ["a", "b"]}')));
    }

    public function testAClassWithoutAConstructorTakesNothing(): void
    {
        self::assertEquals(
            new Nothing(),
            MapRequest::to(Nothing::class)(new Psr17Factory()->createServerRequest('GET', '/')),
        );
    }

    public function testFilesUploadedAreMappedWithTheFormsFields(): void
    {
        $factory = new Psr17Factory();
        $picture = $factory->createUploadedFile(
            $factory->createStream('png'),
            3,
            UPLOAD_ERR_OK,
            'ada.png',
            'image/png',
        );
        $second = $factory->createUploadedFile($factory->createStream('jpg'), 3, UPLOAD_ERR_OK, 'b.jpg', 'image/jpeg');
        $request = $factory->createServerRequest('POST', '/avatar')
            ->withHeader('Content-Type', 'multipart/form-data; boundary=x')
            ->withParsedBody(['name' => 'ada'])
            ->withUploadedFiles(['picture' => $picture, 'more' => [$second]]);

        $avatar = MapRequest::to(Avatar::class)($request);

        self::assertInstanceOf(Avatar::class, $avatar);
        self::assertSame([$picture, [$second]], [$avatar->picture, $avatar->more]);
    }

    public function testAFileNotSentOrNotReceivedIsAProblemOfItsField(): void
    {
        $factory = new Psr17Factory();
        $form = $factory->createServerRequest('POST', '/avatar')
            ->withHeader('Content-Type', 'multipart/form-data; boundary=x')
            ->withParsedBody(['name' => 'ada']);
        $failed = static fn (int $error): UploadedFileInterface => $factory->createUploadedFile(
            $factory->createStream(''),
            0,
            $error,
            'a.png',
        );

        $none = MapRequest::to(Avatar::class)($form->withUploadedFiles(['picture' => $failed(UPLOAD_ERR_NO_FILE)]));
        self::assertInstanceOf(InvalidInput::class, $none);
        self::assertStringStartsWith('Cannot be empty', $none->errors['picture'] ?? '', 'no file chosen: not sent');
        self::assertEquals(
            new InvalidInput(['picture' => 'the file is too large']),
            MapRequest::to(Avatar::class)($form->withUploadedFiles(['picture' => $failed(UPLOAD_ERR_FORM_SIZE)])),
        );
        self::assertEquals(
            new InvalidInput(['picture' => 'the file could not be received']),
            MapRequest::to(Avatar::class)($form->withUploadedFiles(['picture' => $failed(UPLOAD_ERR_CANT_WRITE)])),
        );
        self::assertEquals(
            new InvalidInput([
                'picture' => 'the file is too large',
                'more.0' => 'the file came only in part: send it again',
            ]),
            MapRequest::to(Avatar::class)($form->withUploadedFiles([
                'picture' => $failed(UPLOAD_ERR_INI_SIZE),
                'more' => [$failed(UPLOAD_ERR_PARTIAL)],
            ])),
            'every problem',
        );
        self::assertEquals(
            new InvalidInput(['picture' => 'the file is too large']),
            MapRequest::to(Avatar::class)($form->withUploadedFiles(['picture' => $failed(UPLOAD_ERR_INI_SIZE)])),
        );
        self::assertEquals(
            new InvalidInput(['more.0' => 'the file came only in part: send it again']),
            MapRequest::to(Avatar::class)($form->withUploadedFiles([
                'picture' => $factory->createUploadedFile($factory->createStream('png'), 3, UPLOAD_ERR_OK),
                'more' => [$failed(UPLOAD_ERR_PARTIAL)],
            ])),
        );
    }
}
