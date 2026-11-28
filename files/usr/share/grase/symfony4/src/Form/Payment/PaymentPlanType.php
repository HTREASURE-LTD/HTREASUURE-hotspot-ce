<?php

namespace App\Form\Payment;

use App\Data\PaymentPlanData;
use App\Entity\Radius\Group;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PaymentPlanType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'payments.plan.name', 'attr' => ['placeholder' => 'payments.plan.name.placeholder']])
            ->add('price', MoneyType::class, ['label' => 'payments.plan.price', 'currency' => 'NGN', 'scale' => 2, 'html5' => true, 'attr' => ['min' => 50, 'step' => '0.01']])
            ->add('group', EntityType::class, [
                'class'        => Group::class,
                'choice_label' => 'name',
                'label'        => 'payments.plan.group',
                'help'         => 'payments.plan.group.help',
                'placeholder'  => '',
            ])
            ->add('description', TextType::class, ['label' => 'payments.plan.description', 'required' => false, 'help' => 'payments.plan.description.help'])
            ->add('sortOrder', IntegerType::class, ['label' => 'payments.plan.sort', 'attr' => ['min' => 0]])
            ->add('active', CheckboxType::class, ['label' => 'payments.plan.active', 'required' => false])
            ->add('save', SubmitType::class, ['label' => 'payments.plan.save']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PaymentPlanData::class]);
    }
}
