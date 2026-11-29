<?php

namespace App\Form\Radius;

use App\Entity\Radius\Group;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Class GroupType
 * Form for editing/creating Radius Groups
 */
class GroupType extends AbstractType
{
    /**
     * @param FormBuilderInterface $builder
     * @param array                $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name')
            ->add(
                'expiry',
                null,
                [
                    'attr'  => ['placeholder' => 'grase.form.NoExpiry'],
                    'label' => 'grase.form.expiry',
                ]
            )
            ->add('expireAfter')
            ->add('maxOctets', null, ['label' => 'grase.form.defaultDataLimit'])
            ->add('maxSeconds', null, ['label' => 'grase.form.defaultTimeLimit'])
            ->add('bandwidthDown', IntegerType::class, [
                'required' => false,
                'label'    => 'grase.form.group.bandwidth-down',
                'help'     => 'grase.form.group.bandwidth.help',
                'attr'     => ['min' => 8, 'step' => 1, 'placeholder' => 'grase.form.group.bandwidth.unlimited'],
            ])
            ->add('bandwidthUp', IntegerType::class, [
                'required' => false,
                'label'    => 'grase.form.group.bandwidth-up',
                'attr'     => ['min' => 8, 'step' => 1, 'placeholder' => 'grase.form.group.bandwidth.unlimited'],
            ])
            ->add('maxDevices', IntegerType::class, [
                'required' => false,
                'label'    => 'grase.form.group.max-devices',
                'help'     => 'grase.form.group.max-devices.help',
                'attr'     => ['min' => 1, 'max' => 50, 'step' => 1, 'placeholder' => 'grase.form.group.max-devices.unlimited'],
            ])
            ->add('comment')
            ->add('save', SubmitType::class);

        $builder->get('maxOctets')
            ->addModelTransformer(
                new CallbackTransformer(
                    // Transform Octets to Megabytes
                    function ($octets) {
                        return $octets === null ? null : $octets / 1024 / 1024;
                    },
                    function ($megabytes) {
                        return $megabytes === null ? null : $megabytes * 1024 * 1024;
                    }
                )
            );

        $builder->get('maxSeconds')
            ->addModelTransformer(
                new CallbackTransformer(
                    // Transform Seconds to Minutes
                    function ($seconds) {
                        return $seconds === null ? null : $seconds / 60;
                    },
                    function ($minutes) {
                        return $minutes === null ? null : $minutes * 60;
                    }
                )
            );
    }

    /**
     * @param OptionsResolver $resolver
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(
            [
                'data_class' => Group::class,
            ]
        );
    }
}
