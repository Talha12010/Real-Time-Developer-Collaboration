<?php

namespace App\Enums;

enum DeploymentEnvironment: string
{
    case Preview = 'preview';
    case Staging = 'staging';
    case Production = 'production';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
