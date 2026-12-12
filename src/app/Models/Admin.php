<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\Notifiable;

/** Order alerts use the shared admin inbox, separate from storefront users. */
class Admin extends Model
{
    use Notifiable;

    protected $table = 'Secx_Admin_User_Master_T';

    public function notifications(): MorphMany
    {
        return $this->morphMany(ConxDatabaseNotification::class, 'notifiable');
    }
}
