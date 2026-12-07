<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Volunteer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;

/**
 * The portal's first step (ADR 0052): the minimum that creates an account,
 * nothing more. Everything else comes on the section pages, saved one at a
 * time.
 *
 * One password box with the theme's Show/Hide toggle instead of a "confirm"
 * box, and length instead of character rules: NIST SP 800-63B rev. 4 asks
 * for 15 characters when the password is the only factor and forbids
 * composition rules. `new-password` lets the browser offer and save a
 * generated one; the app ships no generator of its own.
 *
 * @extends AbstractType<Volunteer>
 */
final class PortalJoinFormType extends AbstractType
{
    public const int PASSWORD_MIN_LENGTH = 15;

    /**
     * Where applicants are local: they apply in person or by email, never
     * online, so UCESCO doesn't collect travel details it has no use for.
     * Checked on the sign-up POST and on the About page, not only by hiding
     * the form.
     */
    public const array LOCAL_COUNTRIES = ['KE', 'UG'];

    public const string LOCAL_APPLICANTS_MESSAGE = 'UCESCO welcomes applicants who live in Kenya or Uganda directly, without the online application: visit a UCESCO office with your CV and supporting documents, or send your CV and an application letter to info@ucesco.org.';

    /**
     * A portal country list's top: Kenya and Uganda, then where volunteers
     * most often live. The same on /join and the About page; staff lists
     * stay alphabetical.
     *
     * @param list<string> $mostCommon
     *
     * @return list<string>
     */
    public static function preferredCountries(array $mostCommon): array
    {
        return array_values(array_unique([...self::LOCAL_COUNTRIES, ...$mostCommon]));
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'empty_data' => '',
                'label' => 'First name',
                'attr' => ['autocomplete' => 'given-name'],
            ])
            // Mapped onto the volunteer's contact email; the controller copies
            // it to the account, where it becomes the login.
            ->add('email', EmailType::class, [
                'empty_data' => '',
                'label' => 'Email',
                'help' => 'You will sign in with it.',
                'attr' => ['autocomplete' => 'username'],
                'constraints' => [new NotBlank(message: 'Enter your email address.')],
            ])
            ->add('plainPassword', PasswordType::class, [
                'mapped' => false,
                'label' => 'Choose a password',
                'help' => sprintf('At least %d characters. A short sentence is easy to remember, for example "mangoes taste better in Kibera".', self::PASSWORD_MIN_LENGTH),
                'attr' => [
                    'autocomplete' => 'new-password',
                    'minlength' => self::PASSWORD_MIN_LENGTH,
                    'data-password-length-target' => 'input',
                    'data-action' => 'password-length#update',
                ],
                'row_attr' => [
                    'data-controller' => 'password-length',
                    'data-password-length-min-value' => self::PASSWORD_MIN_LENGTH,
                ],
                'constraints' => [
                    new NotBlank(message: 'Choose a password.'),
                    new Length(
                        min: self::PASSWORD_MIN_LENGTH,
                        max: 4096,
                        minMessage: 'Use at least {{ limit }} characters. A short sentence works well.',
                    ),
                    // Have I Been Pwned, by k-anonymity: only 5 characters of
                    // the hash leave the server. If the service is down the
                    // sign-up goes ahead rather than failing.
                    new NotCompromisedPassword(
                        message: 'This password has appeared in a data breach elsewhere. Please choose another.',
                        skipOnError: true,
                    ),
                ],
            ])
            ->add('privacyNotice', CheckboxType::class, [
                'mapped' => false,
                'label' => 'I have read how UCESCO uses my information.',
                'constraints' => [new IsTrue(message: 'Please read how UCESCO uses your information, then tick the box.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Volunteer::class]);
    }
}
