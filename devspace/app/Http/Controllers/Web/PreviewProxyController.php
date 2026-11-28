<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class PreviewProxyController extends Controller
{
    public function __invoke(Request $request, Project $project, string $path = ''): Response
    {
        Gate::authorize('view', $project);

        $workspace = $project->workspace;

        abort_unless($workspace && $workspace->port, 404, 'This project has no running preview.');
        abort_unless($workspace->isRunning(), 503, 'The workspace is stopped. Start it to use the preview.');

        $url = 'http://127.0.0.1:'.$workspace->port.'/'.ltrim($path, '/');

        $query = $request->getQueryString();

        if ($query) {
            $url .= '?'.$query;
        }

        try {
            $response = Http::timeout(30)
                ->withoutVerifying()
                ->withHeaders([
                    'Accept' => $request->header('Accept', '*/*'),
                    'Content-Type' => $request->header('Content-Type', 'application/json'),
                ])
                ->send($request->method(), $url, ['body' => $request->getContent()]);
        } catch (\Throwable) {
            return response(
                $this->errorPage($project, $workspace->port),
                502,
                ['Content-Type' => 'text/html; charset=utf-8'],
            );
        }

        $contentType = $response->header('Content-Type') ?: 'text/html; charset=utf-8';
        $body = $response->body();

        if (str_contains($contentType, 'text/html')) {
            $body = $this->rewriteHtml($project, $body);
        }

        return response($body, $response->status(), [
            'Content-Type' => $contentType,
            'Cache-Control' => 'no-store',
            'X-DevSpace-Preview' => '1',
        ]);
    }

    private function rewriteHtml(Project $project, string $html): string
    {
        $prefix = '/preview/'.$project->id;

        $html = preg_replace_callback(
            '#\b(src|href)=(["\'])/(?!/|preview/|api/|build/|storage/)([^"\']*)\2#i',
            fn (array $matches) => $matches[1].'="'.$prefix.'/'.$matches[3].'"',
            $html,
        ) ?? $html;

        if (stripos($html, '<base ') === false && stripos($html, '<head') !== false) {
            $html = preg_replace('#<head([^>]*)>#i', '<head$1><base href="'.$prefix.'/">', $html, 1) ?? $html;
        }

        return $html;
    }

    private function errorPage(Project $project, int $port): string
    {
        $name = htmlspecialchars($project->name, ENT_QUOTES);

        return <<<HTML
<!doctype html><html><head><meta charset="utf-8"><title>{$name} preview</title></head>
<body style="font-family:system-ui;padding:3rem;color:#111">
<h1 style="margin:0 0 .5rem">{$name} preview unavailable</h1>
<p style="color:#555">DevSpace could not reach the application server on internal port {$port}.</p>
<p style="color:#555">Open the workspace terminal and start the dev server, then reload this preview.</p>
</body></html>
HTML;
    }
}
