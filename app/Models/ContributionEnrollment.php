<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContributionEnrollment extends Model
{
    use BelongsToTenant;
    protected $guarded = ['id'];
    protected function casts(): array { return ['first_due_on' => 'immutable_date', 'end_on' => 'immutable_date', 'stopped_at' => 'datetime']; }
    public function plan(): BelongsTo { return $this->belongsTo(ContributionPlan::class, 'contribution_plan_id'); }
    public function associate(): BelongsTo { return $this->belongsTo(Associate::class)->withTrashed(); }
}
