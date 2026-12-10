<?php

namespace App\Enums;

/**
 * The parents' decision on an answer. Only an approved confirmation gets a pass that works at the door.
 */
enum RsvpReview: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
