<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Compatibility;

use ChamberOrchestra\FormBundle\Attribute\ApiPayload;
use ChamberOrchestra\OpenApiDocBundle\Command\OpenApiDocGenerator;
use ChamberOrchestra\OpenApiDocBundle\Tests\Support\JsonSchemaTestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Yaml\Yaml;

/** Run separately against an installed FormBundle or a local FORM_BUNDLE_DIR checkout. */
final class FormInputTest extends TestCase
{
    private function generate(array $responses = []): array
    {
        $responses['CustomValidation'] = ['description' => 'Custom validation'];
        if ($dir = \getenv('FORM_BUNDLE_DIR')) {
            $loader = require __DIR__.'/../../vendor/autoload.php';
            $loader->addPsr4('ChamberOrchestra\\FormBundle\\', $dir.'/src', true);
        }
        self::assertTrue(\class_exists(ApiPayload::class), 'Set FORM_BUNDLE_DIR to a checkout with the API input attributes.');
        $kernel = new JsonSchemaTestKernel('test', true);
        $kernel->boot();
        $output = \tempnam(\sys_get_temp_dir(), 'oa-form-');
        $proto = $output.'.yaml';
        try {
            \file_put_contents($proto, Yaml::dump(['components' => ['responses' => $responses]]));
            $command = new CommandTester($kernel->getContainer()->get('test.'.OpenApiDocGenerator::class));
            self::assertSame(0, $command->execute(['--src' => __DIR__.'/Actions', '--output' => $output, '--proto' => $proto]));
            self::assertStringNotContainsString('Skipping class', $command->getDisplay());

            return Yaml::parseFile($output);
        } finally {
            $kernel->shutdown();
            \unlink($output);
            \unlink($proto);
        }
    }

    public function testDtoContractThroughSourceScanAndYaml(): void
    {
        $doc = $this->generate();
        $post = $doc['paths']['/submit']['post'];
        $get = $doc['paths']['/search']['get'];
        self::assertTrue($post['requestBody']['required']);
        $schema = $post['requestBody']['content']['application/json']['schema'];
        $input = $doc['components']['schemas'][\basename($schema['$ref'])];
        self::assertFalse($input['additionalProperties']);
        self::assertSame(['name', 'nested'], $input['required']);
        self::assertTrue($input['properties']['active']['default']);
        $filter = $post['parameters'][0];
        self::assertSame('filter', $filter['name']);
        self::assertSame('deepObject', $filter['style']);
        self::assertTrue($filter['explode']);
        self::assertFalse($filter['required']);
        self::assertFalse($doc['components']['schemas'][\basename($filter['schema']['$ref'])]['additionalProperties']);
        self::assertArrayNotHasKey('requestBody', $get);
        self::assertSame('page', $get['parameters'][0]['name']);
        self::assertSame(1, $get['parameters'][0]['schema']['default']);
        self::assertEqualsCanonicalizing([200, 422], \array_keys($get['responses']));
        self::assertEqualsCanonicalizing([200, 400, 413, 415, 422], \array_keys($post['responses']));
        $problem = $post['responses'][422]['content']['application/problem+json']['schema'];
        self::assertSame($problem, $get['responses'][422]['content']['application/problem+json']['schema']);
        self::assertSame('string', $problem['properties']['violations']['items']['properties']['propertyPath']['type']);
    }

    public function testGroupsAndExplicitResponseWin(): void
    {
        $doc = $this->generate(['ValidationError' => ['description' => 'Fallback']]);
        $op = $doc['paths']['/publish']['post'];
        $schemas = $doc['components']['schemas'];
        $input = $schemas[\basename($op['requestBody']['content']['application/json']['schema']['$ref'])];
        self::assertSame(['title'], \array_keys($input['properties']));
        self::assertSame(5, $input['properties']['title']['minLength']);
        $filter = $schemas[\basename($op['parameters'][0]['schema']['$ref'])];
        self::assertSame(['id'], \array_keys($filter['properties']));
        self::assertSame(['$ref' => '#/components/responses/CustomValidation'], $op['responses'][422]);
        $output = $schemas[\basename($op['responses'][201]['content']['application/json']['schema']['properties']['data']['$ref'])];
        self::assertSame(['id'], \array_keys($output['properties']));
        self::assertArrayNotHasKey('additionalProperties', $output);
    }

    public function testSharedErrorsHavePriority(): void
    {
        $refs = [400 => 'BadRequestError', 413 => 'PayloadTooLargeError', 415 => 'UnsupportedMediaTypeError', 422 => 'ValidationError'];
        $doc = $this->generate(\array_fill_keys($refs, ['description' => 'Custom']));
        foreach ($refs as $code => $name) {
            self::assertSame(['$ref' => '#/components/responses/'.$name], $doc['paths']['/submit']['post']['responses'][$code]);
        }
    }
}
