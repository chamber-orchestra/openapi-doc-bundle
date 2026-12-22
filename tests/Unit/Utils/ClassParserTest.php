<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Utils;

use ChamberOrchestra\OpenApiDocBundle\Utils\ClassParser;
use PHPUnit\Framework\TestCase;

final class ClassParserTest extends TestCase
{
    public function testFindsNamedClassAfterReferencesAndAnonymousClasses(): void
    {
        $source = <<<'PHP'
            <?php
            namespace Acme\Http;
            $ref = Foo::class;
            $handler = new class implements Handler {};
            #[Operation(responses: [Dto::class])]
            final class /* endpoint */ Endpoint {}
            PHP;

        self::assertSame('Acme\Http\Endpoint', (new ClassParser())->extractClass('unused', $source));
    }

    public function testIgnoresNonDeclarations(): void
    {
        $parser = new ClassParser();
        self::assertNull($parser->extractClass('unused', '<?php namespace App; return Foo::class;'));
        self::assertNull($parser->extractClass('unused', '<?php namespace App; return new class {};'));
        self::assertSame('App\Run', $parser->extractClass('unused', '<?php namespace App; final class Run {}'));
    }
}
