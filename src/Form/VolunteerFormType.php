<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Skill;
use App\Entity\Source;
use App\Entity\Volunteer;
use App\Enum\Gender;
use App\Repository\SkillRepository;
use App\Repository\SourceRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Regex;

final class VolunteerFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, ['empty_data' => ''])
            // Optional — see ADR 0014. No 'empty_data' here, deliberately:
            // a blank submission must store null, not an empty string.
            ->add('lastName', TextType::class, ['required' => false])
            ->add('email', EmailType::class, ['required' => false])
            ->add('phone', PhoneNumberType::class, [
                'default_region' => $builder->getData() instanceof Volunteer ? $builder->getData()->getCountryOfResidence() : null,
            ])
            // The profile fields are all optional, with no 'empty_data', for the
            // same reason as lastName (ADR 0032).
            ->add('nationality', CountryType::class, ['required' => false, 'placeholder' => '—'])
            ->add('countryOfResidence', CountryType::class, ['required' => false, 'placeholder' => '—'])
            ->add('dateOfBirth', DateType::class, [
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('gender', EnumType::class, [
                'class' => Gender::class,
                'required' => false,
                'placeholder' => '—',
                'choice_label' => static fn(Gender $gender): string => $gender->label(),
                'help' => 'Used to pair volunteers for shared accommodation. Admins can also read it through an AI assistant.',
            ])
            ->add('profession', TextType::class, ['required' => false])
            ->add('skills', EntityType::class, [
                'class' => Skill::class,
                'choice_label' => 'name',
                'query_builder' => static fn(SkillRepository $skills): QueryBuilder => $skills->createOrderedByNameQueryBuilder(),
                'manage_route' => 'skill_index',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'by_reference' => false,
            ])
            // Optional: existing volunteers can't be truthfully backfilled (ADR 0041).
            ->add('sources', EntityType::class, [
                'class' => Source::class,
                'choice_label' => 'name',
                'query_builder' => static fn(SourceRepository $sources): QueryBuilder => $sources->createOrderedByNameQueryBuilder(),
                'manage_route' => 'source_index',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'by_reference' => false,
                'help' => 'How they heard of UCESCO — tick every channel that applies.',
            ])
            ->add('interests', TextareaType::class, ['required' => false])
            ->add('emergencyContacts', TextareaType::class, [
                'required' => false,
                'help' => 'Name, relationship and phone number, one contact per line.',
            ])
            ->add('accommodationPreference', TextType::class, ['required' => false])
            ->add('pickupAirport', TextType::class, [
                'required' => false,
                'label' => 'Airport for pickup',
            ])
            ->add('supervisor', TextType::class, ['required' => false])
            // Unmapped: the controller encrypts it into passportNumberCiphertext
            // (ADR 0033), so the plain number never reaches the entity.
            ->add('passportNumber', TextType::class, [
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new Length(max: 20),
                    new Regex(pattern: '/^[A-Za-z0-9 ]*$/', message: 'A passport number has letters and digits only.'),
                ],
            ])
            ->add('passportExpiresOn', DateType::class, [
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'label' => 'Passport expiry date',
            ])
            ->add('driveFolderUrl', UrlType::class, [
                'required' => false,
                'label' => 'GDrive folder URL',
                'default_protocol' => 'https',
            ])
            // Unmapped: the controller re-encodes the upload before it becomes a
            // VolunteerPhoto (ADR 0032). Listing the types in `accept` makes iOS
            // convert HEIC to JPEG on upload.
            ->add('photo', FileType::class, [
                'mapped' => false,
                'required' => false,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
                'constraints' => [
                    new Image(
                        maxSize: '10M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                        mimeTypesMessage: 'Upload a JPEG, PNG or WebP picture.',
                        // Decoding costs ~4 bytes a pixel; this keeps one upload
                        // well inside PHP's memory limit on a small VPS.
                        maxPixels: 25_000_000,
                    ),
                ],
            ]);

        $volunteer = $builder->getData();
        if ($volunteer instanceof Volunteer && null !== $volunteer->getPhoto()) {
            $builder->add('removePhoto', CheckboxType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Remove the current photo',
            ]);
        }

        // The intro form's other answers (brainstorm 15). Handles more often
        // than URLs, so plain text.
        $builder
            ->add('instagram', TextType::class, ['required' => false])
            ->add('facebook', TextType::class, ['required' => false])
            ->add('twitter', TextType::class, ['required' => false, 'label' => 'Twitter / X'])
            ->add('tiktok', TextType::class, ['required' => false, 'label' => 'TikTok'])
            ->add('linkedin', TextType::class, ['required' => false, 'label' => 'LinkedIn'])
            ->add('hobbies', TextareaType::class, ['required' => false])
            ->add('freeTimeActivities', TextareaType::class, ['required' => false, 'label' => 'Free-time activities wished'])
            ->add('motivation', TextareaType::class, ['required' => false, 'label' => 'Why UCESCO'])
            ->add('skillsDescription', TextareaType::class, ['required' => false, 'label' => 'Skills, in their words'])
            ->add('experienceWithChildren', ChoiceType::class, [
                'required' => false,
                'label' => 'Previous volunteering with children',
                'choices' => ['Yes' => true, 'No' => false],
                'placeholder' => '—',
            ])
            ->add('employer', TextType::class, ['required' => false])
            ->add('education', TextType::class, ['required' => false, 'label' => 'School / university'])
            ->add('favouriteFood', TextType::class, ['required' => false])
            ->add('accommodationAddress', TextType::class, ['required' => false])
            ->add('legacyRecord', TextareaType::class, [
                'required' => false,
                // Often several lines; tall enough to read them without scrolling.
                'attr' => ['rows' => 6],
                'help' => 'Values from the legacy volunteer workbook that have no field of their own.',
            ]);

        // No Active checkbox: active is read from the volunteer's stays (ADR 0026).
        $builder->add('notes', TextareaType::class, ['required' => false, 'attr' => ['rows' => 6]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Volunteer::class]);
    }
}
