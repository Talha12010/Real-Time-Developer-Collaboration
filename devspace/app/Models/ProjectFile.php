<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectFile extends Model
{
    use SoftDeletes;

    protected $table = 'files';

    protected $fillable = [
        'project_id',
        'path',
        'name',
        'extension',
        'language',
        'content',
        'is_directory',
        'size',
        'checksum',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_directory' => 'bool',
            'size' => 'integer',
        ];
    }

    public static function languageForPath(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'php', 'blade.php' => 'php',
            'js', 'mjs', 'cjs' => 'javascript',
            'ts', 'tsx' => 'typescript',
            'jsx' => 'javascript',
            'json' => 'json',
            'html', 'htm' => 'html',
            'css' => 'css',
            'scss', 'sass' => 'scss',
            'less' => 'less',
            'md', 'markdown' => 'markdown',
            'py' => 'python',
            'java' => 'java',
            'cs' => 'csharp',
            'go' => 'go',
            'rs' => 'rust',
            'rb' => 'ruby',
            'sql' => 'sql',
            'sh', 'bash', 'zsh' => 'shell',
            'yml', 'yaml' => 'yaml',
            'xml' => 'xml',
            'toml' => 'ini',
            'env', 'ini', 'conf' => 'ini',
            'dockerfile' => 'dockerfile',
            default => 'plaintext',
        };
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FileVersion::class, 'file_id');
    }
}
