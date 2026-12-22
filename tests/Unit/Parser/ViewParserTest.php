<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Parser;

use ChamberOrchestra\OpenApiDocBundle\Describer\DescriberInterface;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Parser\PropertyParser;
use ChamberOrchestra\OpenApiDocBundle\Parser\PublicPropertyParser;
use ChamberOrchestra\OpenApiDocBundle\Parser\ViewParser;
use ChamberOrchestra\OpenApiDocBundle\Utils\TypeConverter;
use ChamberOrchestra\ViewBundle\View\ViewInterface;
use PHPUnit\Framework\TestCase;

final class ViewParserTest extends TestCase
{
    public function testBuiltInViewPropertiesSkipIterableClassLookup(): void
    {
        $view = new class implements ViewInterface {
            public string $name;
            public ?int $age;
            public bool $active;
            public array $tags;
        };

        $describer = $this->createStub(DescriberInterface::class);
        $types = new TypeConverter();
        $parser = new ViewParser($describer, new PropertyParser(), $types, new PublicPropertyParser($types, $describer));
        $lookups = [];
        $spy = static function (string $class) use (&$lookups): void {
            if (\in_array($class, ['string', 'int', 'bool', 'array'], true)) {
                $lookups[] = $class;
            }
        };
        \spl_autoload_register($spy, true, true);
        try {
            $component = new Component();
            $parser->parse($component, new \ReflectionClass($view));
        } finally {
            \spl_autoload_unregister($spy);
        }

        self::assertSame(['string', 'integer', 'boolean', 'array'], \array_column($component->properties, 'type'));
        self::assertSame(['name', 'active', 'tags'], $component->required);
        self::assertSame([], $lookups);
    }
}
