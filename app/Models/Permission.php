<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    protected $fillable = ['name', 'label', 'group_name'];

    public function roles()
    {
        return $this->belongsToMany(Role::class);
    }

    public function staffs()
    {
        return $this->belongsToMany(Staff::class, 'permission_staff');
    }
}
