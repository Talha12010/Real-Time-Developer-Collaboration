<?php

namespace App\Services;

use App\Models\EnvironmentVariable;
use App\Models\Project;
use App\Models\User;
use App\Services\Workspace\WorkspaceService;
use Illuminate\Validation\ValidationException;

class EnvironmentVariableService
{
    public function __construct(
        private WorkspaceService $workspaces,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsert(Project $project, User $user, array $data): EnvironmentVariable
    {
        $key = strtoupper(trim((string) $data['key']));

        if (! preg_match('/^[A-Z][A-Z0-9_]{0,127}$/', $key)) {
            throw ValidationException::withMessages(['key' => 'Keys must contain only A-Z, 0-9 and underscores, starting with a letter.']);
        }

        $variable = EnvironmentVariable::updateOrCreate(
            ['project_id' => $project->id, 'key' => $key],
            [
                'value' => (string) $data['value'],
                'is_secret' => (bool) ($data['is_secret'] ?? false),
                'created_by' => $user->id,
            ],
        );

        $this->writeEnvFile($project);

        $this->audit->log('environment.variable_updated', $variable, $user, $project->organization_id, $project->id, [
            'key' => $key,
        ]);

        return $variable;
    }

    public function delete(Project $project, EnvironmentVariable $variable, User $user): void
    {
        $key = $variable->key;
        $variable->delete();

        $this->writeEnvFile($project);

        $this->audit->log('environment.variable_deleted', null, $user, $project->organization_id, $project->id, [
            'key' => $key,
        ]);
    }

    public function writeEnvFile(Project $project): void
    {
        $variables = $project->environmentVariables()->get();

        $lines = $variables->map(function (EnvironmentVariable $variable) {
            $value = str_replace('"', '\"', (string) $variable->value);

            return $variable->key.'="'.$value.'"';
        });

        $this->workspaces->writePath($project, '.env', $lines->implode("\n")."\n");
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(Project $project): array
    {
        return $project->environmentVariables()
            ->orderBy('key')
            ->get()
            ->map(fn (EnvironmentVariable $variable) => [
                'id' => $variable->id,
                'key' => $variable->key,
                'value' => $variable->maskedValue(),
                'is_secret' => $variable->is_secret,
                'updated_at' => $variable->updated_at?->toIso8601String(),
            ])
            ->all();
    }
}
