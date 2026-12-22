<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

use ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\TestCase;

final class DocumentReuseTest extends TestCase
{
    private function operation(string $name): Operation
    {
        $operation = new Operation();
        $operation->path = '/'.$name;
        $operation->method = 'POST';

        return $operation;
    }

    public function testResponseMediaStatusShapeAndHeadersAreIndependent(): void
    {
        $component = new Component();
        $component->id = 'Book';
        $operations = [];
        foreach (['plain', 'limited', 'list', 'xml', 'combined', 'custom', 'other'] as $name) {
            $op = $this->operation($name);
            $op->responses = [201 => $component];
            $operations[$name] = $op;
        }
        $operations['limited']->rateLimited = $operations['limited']->exposeRateLimitHeaders = true;
        $operations['list']->responseShape = ResponseShape::LIST;
        $operations['xml']->responseContentType = 'application/xml';
        $xml = clone $component;
        $xml->status = 201;
        $xml->headers = ['Content-Type' => 'application/xml'];
        $operations['combined']->responses[0] = $xml;
        $operations['custom']->responseShape = ResponseShape::PAGINATED_LIST;
        $operations['custom']->metadataSchema = (object) ['id' => 'Extra'];
        [$paths] = (new OpenApiSerializer())->serializePaths($operations, null);
        $paths['/plain']['post']['responses'][201]['description'] = 'change';
        $read = static fn (string $name) => $paths['/'.$name]['post']['responses'][201];
        self::assertSame('Book', $read('other')['description']);
        self::assertArrayNotHasKey('headers', $read('other'));
        self::assertArrayHasKey('headers', $read('limited'));
        self::assertSame('array', $read('list')['content']['application/json']['schema']['properties']['data']['type']);
        self::assertSame(['application/xml'], \array_keys($read('xml')['content']));
        self::assertSame(['application/json', 'application/xml'], \array_keys($read('combined')['content']));
        self::assertSame('#/components/schemas/Extra', $read('custom')['content']['application/json']['schema']['properties']['metadata']['$ref']);
    }

    public function testBodiesKeepNullFalseTrueAndMediaListOrderSeparate(): void
    {
        $input = new Component();
        $input->id = 'Input';
        $ops = [];
        foreach ([null, false, true, true, true, false] as $i => $required) {
            $op = $this->operation('op'.$i);
            $op->request = $input;
            $op->mappedBodyRequired = $required;
            $op->mappedBodyIsList = 3 === $i;
            if (4 === $i) {
                $op->mappedContentTypes = ['text/plain', 'application/json'];
            }
            $ops[] = $op;
        }
        [$paths] = (new OpenApiSerializer())->serializePaths($ops, null);
        $paths['/op1']['post']['requestBody']['content']['application/json']['schema'] = [];
        $read = static fn (int $i) => $paths['/op'.$i]['post']['requestBody'];
        self::assertArrayNotHasKey('required', $read(0));
        self::assertFalse($read(1)['required']);
        self::assertTrue($read(2)['required']);
        self::assertSame('array', $read(3)['content']['application/json']['schema']['type']);
        self::assertSame(['text/plain', 'application/json'], \array_keys($read(4)['content']));
        self::assertSame('#/components/schemas/Input', $read(5)['content']['application/json']['schema']['$ref']);
    }

    public function testEmptyQueryAndHeaderDefaultsNeverOverrideExplicitValues(): void
    {
        $first = $this->operation('first');
        $first->queryParameters = $first->headerParameters = ['key' => []];
        $second = clone $first;
        $second->path = '/second';
        $third = clone $first;
        $third->path = '/third';
        $third->queryParameters['key'] = ['name' => 'custom', 'required' => true, 'schema' => ['type' => 'integer']];
        $third->headerParameters['key'] = ['schema' => null, 'description' => 'custom'];
        [$paths] = (new OpenApiSerializer())->serializePaths([$first, $second, $third], null);
        $paths['/first']['post']['parameters'][0]['schema']['type'] = 'changed';
        $params = $paths['/second']['post']['parameters'];
        self::assertSame(['query', 'header'], \array_column($params, 'in'));
        self::assertSame(['type' => 'string'], $params[0]['schema']);
        $custom = $paths['/third']['post']['parameters'];
        self::assertSame('custom', $custom[0]['name']);
        self::assertTrue($custom[0]['required']);
        self::assertSame(['type' => 'integer'], $custom[0]['schema']);
        self::assertSame(['type' => 'string'], $custom[1]['schema']);
    }

    public function testArrayObjectKeepsNullAndOrderWhileAddingExtensions(): void
    {
        $source = new \ArrayObject(['type' => 'object', 'x-old' => null]);
        $component = new Component();
        $component->schema = $source;
        $component->id = 'Dto';
        $component->extensions = ['x-old' => 'ignored', 'x-a' => false, 'x-b' => ['test'], 'x-c' => 0];
        $data = (new OpenApiSerializer())->serializeComponents([$component])['schemas']['Dto'];
        self::assertSame(['type' => 'object', 'x-old' => null, 'x-a' => false, 'x-b' => ['test'], 'x-c' => 0], $data->getArrayCopy());
        self::assertSame(['type' => 'object', 'x-old' => null], $source->getArrayCopy());
    }

    public function testArrayObjectSubclassesAndWideExtensionSetsPreserveExistingKeys(): void
    {
        $custom = new class(['x-null' => null]) extends \ArrayObject {
            public function offsetExists(mixed $key): bool
            {
                return false;
            }
        };
        foreach ([$custom, new \ArrayObject(['x-null' => null])] as $source) {
            foreach ([1, 8, 9, 32] as $width) {
                $component = new Component();
                $component->schema = $source;
                $component->id = 'Dto';
                $component->extensions = ['x-null' => 'ignored'];
                for ($i = 1; $i < $width; ++$i) {
                    $component->extensions['x-'.$i] = $i;
                }
                $schema = (new OpenApiSerializer())->serializeComponents([$component])['schemas']['Dto'];
                self::assertSame(['x-null' => null] + $component->extensions, $schema->getArrayCopy());
            }
        }
    }
}
