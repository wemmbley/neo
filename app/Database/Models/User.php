<?php

namespace App\Database\Models;

use App\Database\Factories\UserFactory;
use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\Hidden;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Attributes\SoftDeletes;
use Neo\Information\Persistence\ORM\Attributes\UseFactory;
use Neo\Information\Persistence\ORM\Model;
use Neo\Security\Authentication\Concerns\AuthenticatableTrait;
use Neo\Security\Authentication\Contracts\Authenticatable;
use Neo\Security\Authorization\Concerns\HasRoles;
use Neo\Security\Authorization\Gate\Authorizable;

#[UseFactory(UserFactory::class)]
#[SoftDeletes]
class User extends Model implements Authenticatable
{
    use AuthenticatableTrait, Authorizable, HasRoles;

    #[PrimaryKey]
    public int $id;

    public string $email;

    #[Hidden]
    public string $password;

    #[Column('email_verified_at')]
    public ?string $emailVerifiedAt;

    #[Column('remember_token')]
    public ?string $rememberToken;

    #[Column('created_at')]
    public ?string $createdAt;

    #[Column('updated_at')]
    public ?string $updatedAt;

    #[Column('deleted_at')]
    public ?string $deletedAt;

}