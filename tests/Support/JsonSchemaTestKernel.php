<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Support;

use ChamberOrchestra\OpenApiDocBundle\Builder\DocumentBuilder;
use ChamberOrchestra\OpenApiDocBundle\Command\OpenApiDocGenerator;
use ChamberOrchestra\OpenApiDocBundle\Describer\ComponentDescriber;
use ChamberOrchestra\OpenApiDocBundle\Describer\OperationDescriber;
use ChamberOrchestra\OpenApiDocBundle\OpenApiDocBundle;
use ChamberOrchestra\OpenApiDocBundle\Registry\ComponentRegistry;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\JsonSchema\SchemaGeneratorInterface;

final class JsonSchemaTestKernel extends Kernel
{
    public function registerBundles(): iterable
    {
        // Mirrors an existing Symfony 8.2 app: the Framework RequiredBundle loads JsonSchema.
        return [new FrameworkBundle(), new OpenApiDocBundle()];
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(static function (ContainerBuilder $container): void {
            $container->loadFromExtension('framework', [
                'secret' => 'json-schema-test',
                'serializer' => ['enabled' => true],
                'property_info' => ['enabled' => true],
                'validation' => ['enabled' => true],
                'form' => ['enabled' => true],
            ]);
            foreach ([OperationDescriber::class, ComponentDescriber::class, DocumentBuilder::class, ComponentRegistry::class, OpenApiSerializer::class, OpenApiDocGenerator::class, SchemaGeneratorInterface::class] as $id) {
                $container->setAlias('test.'.$id, $id)->setPublic(true);
            }
        });
    }

    public function getCacheDir(): string
    {
        return \sys_get_temp_dir().'/chamber-openapi-json-schema-'.\getmypid();
    }

    public function getLogDir(): string
    {
        return $this->getCacheDir().'/log';
    }
}
