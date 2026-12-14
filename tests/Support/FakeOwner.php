<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Eloquent\Model;

final class FakeOwner extends Model
{
    public $timestamps = false;

    protected $table = 'fake_owners';

    protected $fillable = ['name'];
}
