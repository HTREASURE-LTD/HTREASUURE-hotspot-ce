<?php

namespace App\Form\Payment;

use App\Data\PaymentSettingsData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PaymentSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $secret = static fn (string $label, string $help) => [
            'label'    => $label,
            'help'     => $help,
            'required' => false,
            'attr'     => ['autocomplete' => 'off', 'spellcheck' => 'false', 'placeholder' => 'grase.form.payments.keep'],
        ];
        $builder
            ->add('enabled', CheckboxType::class, ['label' => 'grase.form.payments.enabled', 'required' => false])
            ->add('paystackSecret', PasswordType::class, $secret('grase.form.payments.paystack-secret', 'grase.form.payments.paystack-secret.help'))
            ->add('removePaystack', CheckboxType::class, ['label' => 'grase.form.payments.remove', 'required' => false])
            ->add('flutterwaveSecret', PasswordType::class, $secret('grase.form.payments.flutterwave-secret', 'grase.form.payments.flutterwave-secret.help'))
            ->add('flutterwaveHash', PasswordType::class, $secret('grase.form.payments.flutterwave-hash', 'grase.form.payments.flutterwave-hash.help'))
            ->add('removeFlutterwave', CheckboxType::class, ['label' => 'grase.form.payments.remove', 'required' => false])
            ->add('save', SubmitType::class, ['label' => 'grase.form.portal.save']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PaymentSettingsData::class]);
    }
}
