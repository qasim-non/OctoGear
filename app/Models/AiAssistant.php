<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class AiAssistant extends Model
{
    protected $fillable = ['slug', 'name', 'description'];

    public function prompts(): HasMany
    {
        return $this->hasMany(AiSystemPrompt::class);
    }
}
