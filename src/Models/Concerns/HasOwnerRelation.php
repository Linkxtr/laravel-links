<?php

declare(strict_types=1);

namespace Linkxtr\Links\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

trait HasOwnerRelation
{
    /**
     * Polymorphic owner relationship when owner tracking is enabled.
     *
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo('owner');
    }
}
