<?php

declare(strict_types=1);

namespace App\Form;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Intl\Countries;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A phone number as a country code, picked first, then the number (ADR 0054):
 * applicants left the code out and UCESCO couldn't tell where they were from.
 * Stored as one string in international format, "+254 712 345678", so a local
 * "0712 345678" with Kenya picked comes out right.
 *
 * A stored value that doesn't parse (imported records) is shown as typed and
 * kept as it is while nobody touches it, so it never blocks an unrelated save.
 *
 * @extends AbstractType<string|null>
 */
final class PhoneNumberType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $util = PhoneNumberUtil::getInstance();
        $defaultRegion = $options['default_region'];
        \assert(null === $defaultRegion || \is_string($defaultRegion));

        $builder
            ->add('region', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'Code',
                'label' => 'Country code',
                'choices' => self::regionChoices($util),
                'preferred_choices' => $options['preferred_regions'],
            ])
            ->add('number', TelType::class, [
                'required' => false,
                'label' => 'Number',
                'attr' => ['autocomplete' => 'tel-national'],
            ]);

        /** @var string|null $unparsed the stored value when it couldn't be parsed, so an untouched one survives a save */
        $unparsed = null;

        $builder->addModelTransformer(new CallbackTransformer(
            static function (mixed $phone) use ($util, $defaultRegion, &$unparsed): array {
                if (!\is_string($phone) || '' === trim($phone)) {
                    return ['region' => $defaultRegion, 'number' => null];
                }

                try {
                    $parsed = $util->parse($phone, $defaultRegion);
                } catch (NumberParseException) {
                    $unparsed = $phone;

                    return ['region' => null, 'number' => $phone];
                }

                return [
                    'region' => $util->getRegionCodeForNumber($parsed) ?? $util->getRegionCodeForCountryCode((int) $parsed->getCountryCode()),
                    'number' => $util->format($parsed, PhoneNumberFormat::NATIONAL),
                ];
            },
            static function (mixed $value) use ($util, &$unparsed): ?string {
                $region = \is_array($value) && \is_string($value['region'] ?? null) ? $value['region'] : null;
                $number = \is_array($value) && \is_string($value['number'] ?? null) ? trim($value['number']) : '';

                if ('' === $number) {
                    return null;
                }
                if (null === $region && $number === $unparsed) {
                    return $number;
                }

                try {
                    $parsed = $util->parse($number, $region);
                } catch (NumberParseException $e) {
                    throw new TransformationFailedException($e->getMessage(), 0, $e);
                }
                if (!$util->isPossibleNumber($parsed)) {
                    throw new TransformationFailedException('Not a possible phone number.');
                }

                return $util->format($parsed, PhoneNumberFormat::INTERNATIONAL);
            },
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'default_region' => null,
            // Regions listed above the rest, in this order; none by default.
            'preferred_regions' => [],
            'required' => false,
            'invalid_message' => 'Pick the country code, then the number, for example 712 345678.',
            'error_bubbling' => false,
        ]);
        $resolver->setAllowedTypes('default_region', ['null', 'string']);
        $resolver->setAllowedTypes('preferred_regions', 'string[]');
    }

    /**
     * "Kenya (+254)" => "KE", for every region the phone data covers that
     * has a country name, in name order.
     *
     * @return array<string, string>
     */
    private static function regionChoices(PhoneNumberUtil $util): array
    {
        $choices = [];
        foreach (Countries::getNames() as $region => $name) {
            $code = $util->getCountryCodeForRegion($region);
            if (0 !== $code) {
                $choices[sprintf('%s (+%d)', $name, $code)] = $region;
            }
        }

        return $choices;
    }
}
