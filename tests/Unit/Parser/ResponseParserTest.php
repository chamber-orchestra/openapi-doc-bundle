<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Parser;

use ChamberOrchestra\OpenApiDocBundle\Describer\DescriberInterface;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Parser\ResponseParser;
use PHPUnit\Framework\TestCase;

final class ResponseParserTest extends TestCase
{
    public function testOnlyAnExplicitSuccessPreventsFallback(): void
    {
        $fallback = new Component();
        $describer = $this->createStub(DescriberInterface::class);
        $describer->method('describe')->willReturn($fallback);
        $parser = new ResponseParser($describer);
        foreach ([199, 200, 299, 300, '2XX', 'default', '0200'] as $status) {
            $operation = new Operation();
            $operation->responses = [400 => 'Invalid', $status => 'Explicit'];
            $expected = $operation->responses;
            if (200 !== $status && 299 !== $status) {
                $expected[200] = $fallback;
            }
            $parser->parse($operation, new \ReflectionClass(self::class));
            self::assertSame($expected, $operation->responses);
        }
    }
}
