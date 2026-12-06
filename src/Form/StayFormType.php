<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Branch;
use App\Entity\Stay;
use App\Repository\BranchRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<Stay>
 */
final class StayFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // On the portal (ADR 0052) a volunteer picks among active branches only
        // and gets no "Manage" link: Settings are staff screens.
        $forVolunteer = true === $options['for_volunteer'];
        $builder
            // Every branch, inactive ones labelled rather than hidden: editing
            // an old stay must never force moving it to another branch.
            ->add('branch', EntityType::class, [
                'class' => Branch::class,
                'choice_label' => static fn(Branch $branch) => $branch->getName() . ($branch->isActive() ? '' : ' (inactive)'),
                'query_builder' => $forVolunteer
                    ? static fn(BranchRepository $branches): QueryBuilder => $branches->createOrderedByNameQueryBuilder()->andWhere('b.isActive = true')
                    : static fn(BranchRepository $branches): QueryBuilder => $branches->createOrderedByNameQueryBuilder(),
                'placeholder' => 'Choose a branch',
                'label' => $forVolunteer ? 'UCESCO branch' : null,
            ] + ($forVolunteer ? [] : ['manage_route' => 'branch_index', 'manage_label' => 'branches']))
            ->add('startDate', DateType::class, [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'label' => $forVolunteer ? 'Planned first day' : 'First day',
            ])
            ->add('endDate', DateType::class, [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'label' => $forVolunteer ? 'Planned last day' : 'Last day',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Stay::class, 'for_volunteer' => false]);
        $resolver->setAllowedTypes('for_volunteer', 'bool');
    }
}
