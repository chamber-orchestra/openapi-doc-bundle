<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Utils;

use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Enum\Code;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Enum\Priority;
use ChamberOrchestra\OpenApiDocBundle\Utils\TypeConverter;
use PHPUnit\Framework\TestCase;

final class EnumSchemaTest extends TestCase
{
    public function testEnumValuesCannotBeChangedByAnotherField(): void
    {
        $converter = new TypeConverter();
        $field = $converter->toOpenApiProperty(Priority::class);
        $field['enum'][] = null;

        self::assertSame(['low', 'medium', 'high', null], $field['enum']);
        self::assertSame(['low', 'medium', 'high'], $converter->toOpenApiProperty(Priority::class)['enum']);
        self::assertSame(['low', 'medium', 'high'], $converter->toOpenApiProperty('\\'.Priority::class)['enum']);
        self::assertSame(['type' => 'integer', 'enum' => [0, 42]], $converter->toOpenApiProperty(Code::class));
    }
}
