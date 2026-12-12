<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Negotiation;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Turnout\Http\Negotiation\Accept;
use Turnout\Http\Negotiation\Negotiate;
use Turnout\Http\Negotiation\Negotiated;
use Turnout\Http\Negotiation\NoAcceptableType;
use Turnout\Http\Negotiation\NotAcceptable;
use Turnout\Http\Respond;

/**
 * The type answered in is the one the client takes most, by weight and the most specific range; ties go to the
 * application's order.
 */
final class NegotiateTest extends TestCase
{
    private const array AVAILABLE = ['application/json', 'text/csv', 'text/html'];

    public function testTheTypeTheClientTakesMost(): void
    {
        self::assertSame('text/csv', Accept::of('text/csv')->best(self::AVAILABLE));
        self::assertSame('text/html', Accept::of('text/html;q=0.9, application/json;q=0.5')->best(self::AVAILABLE));
        self::assertSame('application/json', Accept::of('text/*;q=0.5, */*')->best(self::AVAILABLE));
        self::assertSame(
            'text/csv',
            Accept::of('text/*, text/html;q=0.2')->best(self::AVAILABLE),
            'the most specific range gives the weight',
        );
        self::assertSame(
            'text/csv',
            Accept::of('application/json;q=0, */*;q=0.1')->best(self::AVAILABLE),
            'q=0: not at all',
        );
    }

    public function testNoHeaderOrAWildcardTakesTheApplicationsFirst(): void
    {
        self::assertSame('application/json', Accept::of('')->best(self::AVAILABLE));
        self::assertSame('application/json', Accept::of('*/*')->best(self::AVAILABLE));
    }

    public function testNoneTakenIsNull(): void
    {
        self::assertNull(Accept::of('image/png')->best(self::AVAILABLE));
        self::assertNull(Accept::of('text/csv;q=0')->best(['text/csv']));
    }

    public function testARangeThatIsNotOneIsLeftOut(): void
    {
        self::assertSame(1.0, Accept::of('text/csv;q=2')->weight('text/csv'), 'a weight that is not one is left out');
        self::assertSame(0.0, Accept::of('*/csv, nonsense')->weight('text/csv'));
        self::assertSame(1.0, Accept::of('TEXT/CSV; charset=utf-8')->weight('text/csv'));
    }

    public function testTheStepGivesOnWhatCameInWithTheTypeOr406(): void
    {
        $request = new Psr17Factory()->createServerRequest('GET', '/users')->withHeader('Accept', 'text/csv');
        $negotiate = Negotiate::from(['application/json', 'text/csv']);

        $negotiated = $negotiate($request);
        $refused = $negotiate($request->withHeader('Accept', 'image/png'));

        self::assertInstanceOf(Negotiated::class, $negotiated);
        self::assertSame([$request, 'text/csv'], [$negotiated->value, $negotiated->type]);
        self::assertInstanceOf(NoAcceptableType::class, $refused);
        self::assertSame('Negotiate application/json, text/csv', (string) $negotiate);
        $response = new NotAcceptable(new Respond())($refused);
        self::assertSame(406, $response->getStatusCode());
        self::assertSame(
            [
                'title' => 'Not Acceptable',
                'status' => 406,
                'detail' => 'This can be answered in: application/json, text/csv.',
                'available' => ['application/json', 'text/csv'],
            ],
            json_decode((string) $response->getBody(), true),
        );
    }
}
