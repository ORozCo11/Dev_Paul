<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Latest custodian reassignment of a ticket (3NF split of maintenance_tickets). */
class TicketCustodianReassignment extends Model
{
    protected $table = 'ticket_custodian_reassignments';
    protected $primaryKey = 'ticket_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
}
