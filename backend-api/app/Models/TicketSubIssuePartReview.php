<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Donor-part request and its review for one repair line (3NF split of ticket_sub_issues). */
class TicketSubIssuePartReview extends Model
{
    protected $table = 'ticket_sub_issue_part_reviews';
    protected $primaryKey = 'sub_issue_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
}
