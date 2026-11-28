<?php

namespace App\Enums;

enum PullRequestStatus: string
{
    case Open = 'open';
    case Merged = 'merged';
    case Closed = 'closed';
}
