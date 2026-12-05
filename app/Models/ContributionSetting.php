<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ContributionSetting extends Model
{
    use BelongsToTenant;
    protected $guarded = ['id'];
    protected function casts(): array { return ['enabled' => 'boolean']; }
}
