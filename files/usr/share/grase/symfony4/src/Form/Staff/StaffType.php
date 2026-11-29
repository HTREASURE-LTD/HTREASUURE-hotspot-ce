<?php

namespace App\Form\Staff;

use App\Data\StaffData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class StaffType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['is_new']) {
            $builder->add('username', TextType::class, [
                'label' => 'staff.username',
                'help'  => 'staff.username.help',
                'attr'  => ['autocomplete' => 'off', 'autocapitalize' => 'none', 'spellcheck' => 'false'],
            ]);
        }
        $builder
            ->add('role', ChoiceType::class, [
                'label'    => 'staff.role',
                'choices'  => StaffData::ROLES,
                'expanded' => true,
                'help'     => 'staff.role.help',
            ])
            ->add('password', PasswordType::class, [
                'label'    => $options['is_new'] ? 'staff.password' : 'staff.password.new',
                'help'     => $options['is_new'] ? 'staff.password.help' : 'staff.password.keep',
                'required' => $options['is_new'],
                'attr'     => ['autocomplete' => 'new-password'],
            ])
            ->add('save', SubmitType::class, ['label' => 'staff.save']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class'        => StaffData::class,
            'is_new'            => true,
            'validation_groups' => static fn ($form) => $form->getConfig()->getOption('is_new') ? ['Default', 'new'] : ['Default'],
        ]);
        $resolver->setAllowedTypes('is_new', 'bool');
    }
}
