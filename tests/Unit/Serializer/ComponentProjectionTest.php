<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\TestCase;

final class ComponentProjectionTest extends TestCase
{
    public function testExtensionsRespectExistingNullsAndCannotChangeTheirSource(): void
    {
        $schema = ['type' => 'string', 'x-locked' => null];
        $serializer = new OpenApiSerializer();
        foreach ([$schema, new \ArrayObject($schema)] as $original) {
            $c = new Component();
            $c->id = 'Record';
            $c->schema = $original;

            $plain = $serializer->serializeComponents([$c]);
            $plain['schemas']['Record']['type'] = 'boolean';
            self::assertSame($schema, (array) $c->schema);

            $c->extensions = ['x-locked' => 'changed', 'x-extra' => 7];
            $result = $serializer->serializeComponents([$c]);
            self::assertSame($schema + ['x-extra' => 7], (array) $result['schemas']['Record']);
            self::assertSame($schema, (array) $c->schema);
        }
    }
}
