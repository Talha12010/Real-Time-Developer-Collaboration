<?php

namespace App\Enums;

enum ChatType: string
{
    case Direct = 'direct';
    case Project = 'project';
    case Organization = 'organization';
    case Meeting = 'meeting';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
