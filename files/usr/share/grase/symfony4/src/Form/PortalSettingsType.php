<?php

namespace App\Form;

use App\Data\PortalSettingsData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PortalSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('businessName', TextType::class, [
                'label' => 'grase.form.portal.business-name',
                'help'  => 'grase.form.portal.business-name.help',
            ])
            ->add('welcomeMessage', TextareaType::class, [
                'label'    => 'grase.form.portal.welcome',
                'required' => false,
                'attr'     => ['rows' => 2],
            ])
            ->add('headerStyle', ChoiceType::class, [
                'label'    => 'grase.form.portal.header-style',
                'expanded' => true,
                'choices'  => [
                    'grase.form.portal.header-style.logo'    => 'logo',
                    'grase.form.portal.header-style.welcome' => 'welcome',
                ],
            ])
            ->add('accentColour', ColorType::class, [
                'label' => 'grase.form.portal.accent',
                'help'  => 'grase.form.portal.accent.help',
            ])
            ->add('logo', FileType::class, [
                'label'    => 'grase.form.portal.logo',
                'help'     => 'grase.form.portal.logo.help',
                'required' => false,
                'attr'     => ['accept' => 'image/png,image/jpeg,image/webp'],
            ])
            ->add('removeLogo', CheckboxType::class, [
                'label'    => 'grase.form.portal.remove-logo',
                'required' => false,
            ])
            ->add('terms', TextareaType::class, [
                'label'    => 'grase.form.portal.terms',
                'help'     => 'grase.form.portal.terms.help',
                'required' => false,
                'attr'     => ['rows' => 5],
            ])
            ->add('wifiName', TextType::class, [
                'label'    => 'grase.form.portal.wifi-name',
                'help'     => 'grase.form.portal.wifi-name.help',
                'required' => false,
            ])
            ->add('rememberDevices', CheckboxType::class, [
                'label'    => 'grase.form.portal.remember-devices',
                'help'     => 'grase.form.portal.remember-devices.help',
                'required' => false,
            ])
            ->add('supportName', TextType::class, [
                'label'    => 'grase.form.portal.support-name',
                'required' => false,
            ])
            ->add('supportLink', TextType::class, [
                'label'    => 'grase.form.portal.support-link',
                'help'     => 'grase.form.portal.support-link.help',
                'required' => false,
                'attr'     => ['placeholder' => 'https://wa.me/234…  or  tel:+234…'],
            ])
            ->add('showAdminLink', CheckboxType::class, [
                'label'    => 'grase.form.portal.show-admin-link',
                'required' => false,
            ])
            ->add('save', SubmitType::class, ['label' => 'grase.form.portal.save']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PortalSettingsData::class]);
    }
}
