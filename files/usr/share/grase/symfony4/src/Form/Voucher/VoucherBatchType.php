<?php

namespace App\Form\Voucher;

use App\Data\VoucherBatchData;
use App\Entity\Radius\Group;
use App\Util\VoucherService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class VoucherBatchType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'vouchers.form.name',
                'help'  => 'vouchers.form.name.help',
                'attr'  => ['placeholder' => 'vouchers.form.name.placeholder'],
            ])
            ->add('group', EntityType::class, [
                'class'        => Group::class,
                'choice_label' => 'name',
                'label'        => 'vouchers.form.group',
                'help'         => 'vouchers.form.group.help',
            ])
            ->add('quantity', IntegerType::class, [
                'label' => 'vouchers.form.quantity',
                'attr'  => ['min' => 1, 'max' => VoucherService::MAX_PER_BATCH],
            ])
            ->add('price', MoneyType::class, [
                'label'    => 'vouchers.form.price',
                'help'     => 'vouchers.form.price.help',
                'currency' => 'NGN',
                'required' => false,
                'html5'    => true,
                'attr'     => ['min' => 0, 'step' => '0.01'],
            ])
            ->add('prefix', TextType::class, [
                'label'    => 'vouchers.form.prefix',
                'help'     => 'vouchers.form.prefix.help',
                'required' => false,
            ])
            ->add('usernameLength', IntegerType::class, [
                'label' => 'vouchers.form.username-length',
                'attr'  => ['min' => 4, 'max' => 12],
            ])
            ->add('passwordLength', IntegerType::class, [
                'label' => 'vouchers.form.password-length',
                'attr'  => ['min' => 4, 'max' => 16],
            ])
            ->add('create', SubmitType::class, ['label' => 'vouchers.form.create']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => VoucherBatchData::class]);
    }
}
