<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** External-shop details of one repair line (3NF split of ticket_sub_issues). */
class TicketSubIssueExternalWork extends Model
{
    protected $table = 'ticket_sub_issue_external_work';
    protected $primaryKey = 'sub_issue_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
}
