<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Parser;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Describer\ContextualDescriberInterface;
use ChamberOrchestra\OpenApiDocBundle\Describer\DescriberInterface;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Model;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation as OperationModel;
use Symfony\Component\JsonSchema\Direction;

class OperationParser implements OperationParserInterface
{
    public function __construct(private DescriberInterface $componentDescriber)
    {
    }

    public function supports(object $attribute): bool
    {
        return $attribute instanceof \ReflectionAttribute
            && Operation::class === $attribute->getName();
    }

    public function parse(Model $model, object $attribute): Model
    {
        if (!$model instanceof OperationModel || !$attribute instanceof \ReflectionAttribute) {
            throw new \InvalidArgumentException('OperationParser requires an operation model and an operation attribute.');
        }
        $instance = $attribute->newInstance();
        $model->description = $instance->description;
        $model->requestContentType = $instance->requestContentType;
        $model->responseContentType = $instance->responseContentType;
        $model->responseShape = $instance->responseShape;
        $model->queryParameters = $instance->queryParameters;
        $model->headerParameters = $instance->headerParameters;

        $request = $instance->request;
        $requestModel = null;
        if (null !== $request) {
            if (\class_exists($request)) {
                $requestModel = $this->describe($request, Direction::Input, $instance->requestGroups);
            } else {
                $requestModel = new Component();
                $requestModel->id = $request;
            }
        }

        // Same two forms as $request: a view class is described into a component, anything
        // else names a schema already declared in proto.yaml.
        $metadataSchema = $instance->metadataSchema;
        if (null !== $metadataSchema) {
            if (\class_exists($metadataSchema)) {
                $model->metadataSchema = $this->describe($metadataSchema, Direction::Output, $instance->responseGroups);
            } else {
                $metadataModel = new Component();
                $metadataModel->id = $metadataSchema;
                $model->metadataSchema = $metadataModel;
            }
        }

        if (!empty($security = $instance->security)) {
            $modelSecurity = $model->security;
            if (isset($modelSecurity['default'])) {
                foreach ($security as $key => $value) {
                    $security[$key] = \array_merge($value, $modelSecurity['default']);
                }
            }
            $model->security = $security;
        }

        foreach ($instance->responses as $status => $response) {
            if (\is_string($response) && \class_exists($response)) {
                $component = $this->describe($response, Direction::Output, $instance->responseGroups);
                $model->responses[$status] = $component;
            } else {
                $model->responses[$status] = $response;
            }
        }
        $model->request = $requestModel;
        $model->requestGroups = $instance->requestGroups;
        $model->responseGroups = $instance->responseGroups;

        return $model;
    }

    private function describe(string $class, Direction $direction, ?array $groups): Model
    {
        return $this->componentDescriber instanceof ContextualDescriberInterface
            ? $this->componentDescriber->describeFor($class, $direction, $groups)
            : $this->componentDescriber->describe($class);
    }
}
