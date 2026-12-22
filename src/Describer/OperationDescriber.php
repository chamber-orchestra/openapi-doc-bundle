<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Describer;

use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionUnionType;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use function array_merge;

class OperationDescriber extends AbstractDescriber
{
    protected function getItemsToParse(string $class): iterable
    {
        $reflection = new ReflectionClass($class);

        $invoke = $reflection->getMethod('__invoke');
        $returnType = $invoke->getReturnType();

        $types = [];
        if ($returnType instanceof ReflectionUnionType) {
            foreach ($returnType->getTypes() as $type) {
                if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                    $rc = new ReflectionClass($type->getName());
                    if (!$rc->isInterface() && !$rc->isAbstract()) {
                        $types[] = $rc;
                    }
                }
            }
        } elseif ($returnType instanceof ReflectionNamedType && !$returnType->isBuiltin()) {
            $rc = new ReflectionClass($returnType->getName());
            if (!$rc->isInterface() && !$rc->isAbstract()) {
                $types[] = $rc;
            }
        }

        // #[IsGranted] may sit on __invoke() instead of the class.
        // Resolve transport metadata last, after the route and explicit operation overrides.
        $attributes = [];
        $limits = $invoke->getAttributes(RateLimit::class, \ReflectionAttribute::IS_INSTANCEOF);
        foreach ($reflection->getAttributes() as $attribute) {
            if (\is_a($attribute->getName(), RateLimit::class, true)) {
                $limits[] = $attribute;
            } else {
                $attributes[] = $attribute;
            }
        }

        return array_merge($attributes, $invoke->getAttributes(IsGranted::class), $types, $limits, $invoke->getNumberOfParameters() ? [$invoke] : []);
    }

    protected function getModel(): string
    {
        return Operation::class;
    }
}
