<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\TestCase;

final class DocumentTraversalTest extends TestCase
{
    public function testAdditionalMediaPreserveExplicitStatusesAcrossOperations(): void
    {
        $book = new Component();
        $book->id = 'Book';
        $alt = new Component();
        $alt->id = 'OtherBook';
        $alt->headers = ['Content-Type' => 'application/xml'];
        $alt->status = 201;
        $ops = [];
        foreach ([[201 => $book, 0 => $alt], [201 => $book], [0 => $alt, 201 => $book], [201 => $book, 404 => 'Missing']] as $i => $items) {
            $op = new Operation();
            $op->path = '/'.$i;
            $op->method = 'POST';
            $op->responses = $items;
            $ops[] = $op;
        }
        [$paths] = (new OpenApiSerializer())->serializePaths($ops, null);
        $read = static fn (int $i): array => $paths['/'.$i]['post']['responses'][201];
        self::assertSame(['application/json', 'application/xml'], \array_keys($read(0)['content']));
        self::assertSame('OtherBook', $read(0)['description']);
        self::assertSame(['application/json'], \array_keys($read(1)['content']));
        self::assertSame(['application/xml', 'application/json'], \array_keys($read(2)['content']));
        self::assertSame('Book', $read(2)['description']);
        self::assertSame($read(1), $read(3));
        $paths['/0']['post']['responses'][201]['content']['application/json']['example'] = 123;
        self::assertArrayNotHasKey('example', $paths['/1']['post']['responses'][201]['content']['application/json']);
    }

    public function testUnreferencedIdsKeepOrderAndDuplicatesWhenOneNumericIdIsReferenced(): void
    {
        $ops = [];
        foreach (['Absent', '0', '00', 'Absent', 'Other'] as $i => $id) {
            $op = new Operation();
            $op->path = '/'.$i;
            $op->method = 'GET';
            $op->request = new Component();
            $op->request->id = $id;
            $ops[] = $op;
        }
        $ops[4]->parameters = [
            ['schema' => ['$ref' => '#/components/schemas/0']],
            ['schema' => ['$ref' => '#/components/responses/Other']],
            ['schema' => ['$ref' => '#/components/schemas/AbsentX']],
        ];
        [, $excluded] = (new OpenApiSerializer())->serializePaths($ops, null);
        self::assertSame(['Absent', '00', 'Absent', 'Other'], $excluded);
    }

    public function testLargeExclusionListsKeepReferencedComponentsAndDropOrphans(): void
    {
        $components = $ids = $ops = [];
        for ($i = 0; $i < 160; ++$i) {
            $c = new Component();
            $c->id = 'Query'.$i;
            $ids[] = $c->id;
            $components[] = $c;
            $op = new Operation();
            $op->method = 'GET';
            $op->path = '/'.$i;
            $op->request = $c;
            $ops[] = $op;
        }
        $ops[0]->responses[200] = $components[159];
        $serializer = new OpenApiSerializer();
        [, $excluded] = $serializer->serializePaths($ops, null);
        self::assertSame(\array_slice($ids, 0, 159), $excluded);
        $components[159]->schema = ['$ref' => '#/components/schemas/Query42'];
        $out = $serializer->serializeComponents($components, $excluded);
        self::assertSame(['Query42', 'Query159'], \array_keys($out['schemas']));
    }

    public function testTraversalSkipsUnneededBranchesWhenAllRequestedReferencesAreKnown(): void
    {
        $probe = new class(['type' => 'object']) extends \ArrayObject {
            public static int $visits = 0;

            public function getIterator(): \Iterator
            {
                ++self::$visits;

                return parent::getIterator();
            }
        };
        $first = new Component();
        $first->id = 'First';
        $first->schema = $probe;
        $target = new Component();
        $target->id = 'Target';
        $last = new Component();
        $last->id = 'Last';
        $last->schema = new \ArrayObject(['nested' => [['$ref' => '#/components/schemas/Target']]]);
        $serializer = new OpenApiSerializer();
        foreach ([['Missing'], ['Target', 'Target', 'Missing']] as $excluded) {
            $out = $serializer->serializeComponents([$first, $target, $last], $excluded);
            self::assertSame(['First', 'Target', 'Last'], \array_keys($out['schemas']));
            self::assertSame(0, $probe::$visits);
        }
    }
}
