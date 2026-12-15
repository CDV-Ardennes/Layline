<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\UserId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Table;

#[Entity]
#[Table(name: 'app_user')]
class User
{
    #[Id]
    #[Column(type: 'user_id')]
    public private(set) UserId $id;

    #[Column(type: 'email', length: 180)]
    public private(set) Email $email;

    public function __construct(Email $email)
    {
        $this->id = UserId::create();
        $this->email = $email;
    }
}
