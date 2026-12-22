<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

final class OptionalQueryFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('status', ChoiceType::class, ['required' => false, 'choices' => ['open', 'closed']])
            ->add('filter', SimpleFormType::class, ['required' => false])
            ->add('nonNull', SimpleFormType::class, ['required' => false, 'constraints' => [new NotNull()]])
            ->add('nullableStatus', ChoiceType::class, ['required' => false, 'choices' => ['draft'], 'constraints' => [new NotBlank(allowNull: true)]])
            ->add('strictStatus', ChoiceType::class, ['required' => false, 'choices' => ['draft'], 'constraints' => [new NotBlank(allowNull: true), new NotNull()]]);
    }
}
