<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;

/**
 * A signed-in volunteer changes their password on /my/profile: the current
 * one, then the new one under the same rules as /join (ADR 0052).
 *
 * @extends AbstractType<array{currentPassword: string, newPassword: string}>
 */
final class PortalPasswordFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $min = PortalJoinFormType::PASSWORD_MIN_LENGTH;

        $builder
            ->add('currentPassword', PasswordType::class, [
                'label' => 'Current password',
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [
                    new NotBlank(message: 'Enter your current password.'),
                    new UserPassword(message: 'This is not your current password.'),
                ],
            ])
            ->add('newPassword', PasswordType::class, [
                'label' => 'New password',
                'help' => sprintf('At least %d characters. A short sentence works well.', $min),
                'attr' => [
                    'autocomplete' => 'new-password',
                    'minlength' => $min,
                    'data-password-length-target' => 'input',
                    'data-action' => 'password-length#update',
                ],
                'row_attr' => [
                    'data-controller' => 'password-length',
                    'data-password-length-min-value' => $min,
                ],
                'constraints' => [
                    new NotBlank(message: 'Choose a new password.'),
                    new Length(min: $min, max: 4096, minMessage: 'Use at least {{ limit }} characters. A short sentence works well.'),
                    new NotCompromisedPassword(
                        message: 'This password has appeared in a data breach elsewhere. Please choose another.',
                        skipOnError: true,
                    ),
                ],
            ]);
    }
}
