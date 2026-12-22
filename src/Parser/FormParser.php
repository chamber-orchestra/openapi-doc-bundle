<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Parser;

use ChamberOrchestra\OpenApiDocBundle\Describer\DescriberInterface;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Model;
use ChamberOrchestra\OpenApiDocBundle\Model\Property;
use ChamberOrchestra\OpenApiDocBundle\Parser\FormTypeHandler\AbstractFormTypeHandler;
use ChamberOrchestra\OpenApiDocBundle\Parser\FormTypeHandler\FormTypeHandlerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

class FormParser implements ComponentParserInterface
{
    public function __construct(
        private FormFactoryInterface $formFactory,
        private DescriberInterface $describer,
        private iterable $handlers,
    ) {
    }

    public function supports(object $item): bool
    {
        return $item instanceof \ReflectionClass
            && $item->isSubclassOf(FormTypeInterface::class);
    }

    public function parse(Model $model, object $item): Model
    {
        /** @var \ReflectionClass $item */
        /** @var Component $model */
        $form = $this->formFactory->create($item->getName());

        $model->id = $item->getShortName();
        $required = [];
        foreach ($form as $name => $child) {
            $config = $child->getConfig();

            if ($isRequired = $config->getRequired()) {
                $required[] = $name;
            }

            $property = Property::factory($name);
            $model->properties[] = $property;
            $this->findFormType($property, $config);

            if (!$isRequired) {
                $constraints = $config->getOption('constraints') ?? [];
                $rejectsNull = \array_any($constraints, static fn ($constraint): bool => $constraint instanceof NotNull
                    || ($constraint instanceof NotBlank && !$constraint->allowNull));
                if (!$rejectsNull) {
                    $property->nullable = true;
                }
            }
        }

        $model->required = $required;

        return $model;
    }

    private function findFormType(Property $property, $config): void
    {
        $type = $config->getType();

        if (!$builtinFormType = AbstractFormTypeHandler::getBuiltinFormType($type)) {
            /** @var Component $childComponent */
            $childComponent = $this->describer->describe(\get_class($type->getInnerType()));
            $property->ref = $childComponent;

            return;
        }

        $blockPrefix = $builtinFormType->getBlockPrefix();

        /* @var FormTypeHandlerInterface $handler */
        foreach ($this->handlers as $handler) {
            if ($handler->supports($blockPrefix)) {
                $handler->handle($property, $config);

                return;
            }
        }
    }
}
