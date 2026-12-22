<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Parser;

use ChamberOrchestra\OpenApiDocBundle\Describer\ContextualDescriberInterface;
use ChamberOrchestra\OpenApiDocBundle\Describer\DescriberInterface;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Model;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use Symfony\Component\JsonSchema\Direction;

class ResponseParser implements OperationParserInterface
{
    public function __construct(private DescriberInterface $componentDescriber)
    {
    }

    public function supports(object $attribute): bool
    {
        return $attribute instanceof \ReflectionClass;
    }

    public function parse(Model $model, object $reflection): Model
    {
        if (!$model instanceof Operation || !$reflection instanceof \ReflectionClass) {
            throw new \InvalidArgumentException('ResponseParser requires an operation model and a reflected response class.');
        }

        // Skip return-type reflection when a 2xx response is already documented via
        // #[Operation(responses: [...])]. Only matching on 2xx (not all statuses) so that
        // an action which documents only error codes (e.g. '422') still gets the reflected
        // success response added — otherwise the main contract silently disappears.
        foreach ($model->responses as $status => $_) {
            if (\is_int($status) ? $status >= 200 && $status < 300 : 1 === \preg_match('/^2\d\d$/', $status)) {
                return $model;
            }
        }

        /* @var Component $response */
        $response = $this->componentDescriber instanceof ContextualDescriberInterface
            ? $this->componentDescriber->describeFor($reflection->getName(), Direction::Output, $model->responseGroups)
            : $this->componentDescriber->describe($reflection->getName());

        // Components built from a return-type reflection don't carry a status code
        // on their own; default to "200" so OpenApiSerializer doesn't emit a
        // synthetic empty key (see the `?? 200` fallback there).
        $status = (string) ($response->status ?? 200);
        $model->responses[$status] = $response;

        return $model;
    }
}
