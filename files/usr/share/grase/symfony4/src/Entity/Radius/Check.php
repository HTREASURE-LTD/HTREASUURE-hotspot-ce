<?php

namespace App\Entity\Radius;

use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\Index;

/**
 * Check
 */
#[ORM\Table(name: 'radcheck')]
#[ORM\Index(name: 'userattribute', columns: ['UserName', 'Attribute', 'op'])]
#[ORM\Entity(repositoryClass: \App\Entity\Radius\CheckRepository::class)]
class Check
{
    public const GRASE_EXPIRE_AFTER = 'GRASE-ExpireAfter';
    public const EXPIRATION = 'Expiration';
    public const MAX_OCTETS = 'Max-Octets';
    public const MAX_ALL_SESSION = 'Max-All-Session';
    public const AUTH_TYPE = 'Auth-Type';
    public const AUTH_TYPE_VALUE_REJECT = 'Reject';

    /**
     * @var int
     */
    #[ORM\Column(name: 'id', type: 'integer')]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    private $id;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'radiusCheck')]
    #[ORM\JoinColumn(name: 'UserName', referencedColumnName: 'username', nullable: false)]
    private $user;

    /**
     * @var string
     */
    #[ORM\Column(name: 'Attribute', type: 'string', length: 64)]
    private $attribute;

    /**
     * @var string
     */
    #[ORM\Column(name: 'op', type: 'string', length: 2)]
    private $op = ':=';

    /**
     * @var string
     */
    #[ORM\Column(name: 'Value', type: 'string', length: 255)]
    private $value;

    /**
     * Get id
     *
     * @return int
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * Set attribute
     *
     * @param string $attribute
     *
     * @return Check
     */
    public function setAttribute($attribute)
    {
        $this->attribute = $attribute;

        return $this;
    }

    /**
     * Get attribute
     *
     * @return string
     */
    public function getAttribute()
    {
        return $this->attribute;
    }

    /**
     * Set op
     *
     * @param string $op
     *
     * @return Check
     */
    public function setOp($op)
    {
        $this->op = $op;

        return $this;
    }

    /**
     * Get op
     *
     * @return string
     */
    public function getOp()
    {
        return $this->op;
    }

    /**
     * Set value
     *
     * @param string $value
     *
     * @return Check
     */
    public function setValue($value)
    {
        $this->value = $value;

        return $this;
    }

    /**
     * Get value
     *
     * @return string
     */
    public function getValue()
    {
        return $this->value;
    }

    /**
     * Set user
     *
     * @param \App\Entity\Radius\User $user
     *
     * @return Check
     */
    public function setUser(?\App\Entity\Radius\User $user = null)
    {
        $this->user = $user;

        return $this;
    }

    /**
     * Get user
     *
     * @return \App\Entity\Radius\User
     */
    public function getUser()
    {
        return $this->user;
    }
}
