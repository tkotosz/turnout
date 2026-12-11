<?php

declare(strict_types=1);

namespace Turnout\Tests\Trace;

use PHPUnit\Framework\TestCase;
use Turnout\Trace\EditorLink;

/** The address opening a step's file in an editor: by the editor's name, or as given; none by default. */
final class EditorLinkTest extends TestCase
{
    public function testAKnownEditorGivesItsAddressWithTheProjectsFolder(): void
    {
        self::assertSame([
            'vscode://file/work/app/{file}:{line}',
            'zed://file/work/app/{file}:{line}',
            'phpstorm://open?file=/work/app/{file}&line={line}',
        ], [
            EditorLink::template('vscode', '/work/app/'),
            EditorLink::template('zed', '/work/app'),
            EditorLink::template('phpstorm', '/work/app'),
        ]);
    }

    public function testAnAddressGivenIsKeptWithItsPlaces(): void
    {
        self::assertSame(
            'subl://open?url=file:///work/app/{file}&line={line}',
            EditorLink::template('subl://open?url=file://{path}&line={line}', '/work/app'),
        );
        self::assertSame('editor://{file}#{line}', EditorLink::template('editor://{file}#{line}', '/work/app'));
    }

    public function testNoEditorOrAnAddressWithoutItsPlacesGivesNoLinks(): void
    {
        self::assertSame(
            [null, null],
            [EditorLink::template('', '/work/app'), EditorLink::template('notepad', '/work/app')],
        );
    }
}
