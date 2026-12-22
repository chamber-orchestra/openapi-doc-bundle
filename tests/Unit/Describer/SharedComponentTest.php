<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Describer;

use ChamberOrchestra\OpenApiDocBundle\Describer\ComponentDescriber;
use ChamberOrchestra\OpenApiDocBundle\JsonSchema\DtoSchemaDescriber;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Model;
use ChamberOrchestra\OpenApiDocBundle\Parser\ComponentParserInterface;
use ChamberOrchestra\OpenApiDocBundle\Registry\ComponentRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\JsonSchema\Direction;

final class SharedComponentTest extends TestCase
{
    public function testLegacySchemaReusesCanonicalComponentAcrossDirectionsAndAliases(): void
    {
        $parser = $this->createMock(ComponentParserInterface::class);
        $parser->expects(self::once())->method('supports')->willReturn(true);
        $parser->expects(self::once())->method('parse')->willReturnCallback(static function (Component $model): Component {
            $model->id = 'Component';

            return $model;
        });
        $registry = new ComponentRegistry();
        $describer = new ComponentDescriber([$parser], $registry, new DtoSchemaDescriber($registry));
        $component = $describer->describe(Component::class);

        self::assertSame($component, $describer->describeFor(Component::class, Direction::Input, ['write']));
        self::assertSame($component, $describer->describeFor('\\'.\strtolower(Component::class), Direction::Output));
        self::assertSame([$component], $registry->getAll());
    }

    public function testContextualLookupStillHonorsDescribeOverride(): void
    {
        $describer = new class extends ComponentDescriber {
            public int $calls = 0;

            public function __construct()
            {
                parent::__construct([], new ComponentRegistry());
            }

            public function describe(string $class): Model
            {
                ++$this->calls;

                return new Component();
            }
        };
        $a = $describer->describeFor(Component::class, Direction::Input);
        $b = $describer->describeFor(Component::class, Direction::Output);
        self::assertNotSame($a, $b);
        self::assertSame(2, $describer->calls);
    }
}
