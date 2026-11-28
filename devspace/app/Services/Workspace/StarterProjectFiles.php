<?php

namespace App\Services\Workspace;

class StarterProjectFiles
{
    /**
     * @return array<string, string>
     */
    public static function for(string $language, string $name): array
    {
        $readme = "# {$name}\n\nCreated with DevSpace. Start coding in your cloud workspace.\n";

        return match ($language) {
            'javascript', 'typescript' => self::node($name, $language, $readme),
            'python' => self::python($readme),
            'java' => self::java($name, $readme),
            'csharp' => self::dotnet($name, $readme),
            'html' => self::html($name, $readme),
            default => self::php($name, $readme),
        };
    }

    /**
     * @return array<string, string>
     */
    private static function php(string $name, string $readme): array
    {
        return [
            'README.md' => $readme,
            'composer.json' => json_encode([
                'name' => 'devspace/'.strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name)),
                'description' => 'A DevSpace cloud workspace project.',
                'require' => ['php' => '^8.2'],
                'autoload' => ['psr-4' => ['App\\' => 'app/']],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n",
            'public/index.php' => "<?php\n\ndeclare(strict_types=1);\n\n\$name = ".var_export($name, true).";\n\nheader('Content-Type: text/html; charset=utf-8');\n\necho '<!doctype html><html><head><meta charset=\"utf-8\"><title>'.\$name.'</title></head><body style=\"font-family:system-ui;padding:3rem\"><h1>'.\$name.'</h1><p>Running in your DevSpace cloud workspace.</p></body></html>';\n",
            'app/Support/Greeter.php' => "<?php\n\nnamespace App\\Support;\n\nfinal class Greeter\n{\n    public static function greet(string \$name = 'developer'): string\n    {\n        return \"Hello, {\$name}! You are collaborating in DevSpace.\";\n    }\n}\n",
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function node(string $name, string $language, string $readme): array
    {
        $ext = $language === 'typescript' ? 'tsx' : 'jsx';

        return [
            'README.md' => $readme,
            'package.json' => json_encode([
                'name' => strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name)),
                'private' => true,
                'version' => '0.0.0',
                'type' => 'module',
                'scripts' => [
                    'dev' => 'vite --host 0.0.0.0',
                    'build' => 'vite build',
                    'preview' => 'vite preview --host 0.0.0.0',
                ],
                'dependencies' => ['react' => '^19.0.0', 'react-dom' => '^19.0.0'],
                'devDependencies' => ['@vitejs/plugin-react' => '^4.3.4', 'vite' => '^6.0.0'],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n",
            'index.html' => "<!doctype html>\n<html lang=\"en\">\n  <head>\n    <meta charset=\"UTF-8\" />\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\" />\n    <title>{$name}</title>\n  </head>\n  <body>\n    <div id=\"root\"></div>\n    <script type=\"module\" src=\"/src/main.{$ext}\"></script>\n  </body>\n</html>\n",
            "src/main.{$ext}" => $language === 'typescript'
                ? "import React from 'react';\nimport { createRoot } from 'react-dom/client';\nimport App from './App';\n\ncreateRoot(document.getElementById('root')!).render(\n  <React.StrictMode>\n    <App />\n  </React.StrictMode>,\n);\n"
                : "import React from 'react';\nimport { createRoot } from 'react-dom/client';\nimport App from './App';\n\ncreateRoot(document.getElementById('root')).render(\n  <React.StrictMode>\n    <App />\n  </React.StrictMode>,\n);\n",
            "src/App.{$ext}" => "export default function App() {\n  return (\n    <main style={{ fontFamily: 'system-ui', padding: '3rem' }}>\n      <h1>".$name."</h1>\n      <p>Running in your DevSpace cloud workspace.</p>\n    </main>\n  );\n}\n",
            'vite.config.js' => "import { defineConfig } from 'vite';\nimport react from '@vitejs/plugin-react';\n\nexport default defineConfig({\n  plugins: [react()],\n  server: { host: '0.0.0.0' },\n});\n",
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function python(string $readme): array
    {
        return [
            'README.md' => $readme,
            'requirements.txt' => "flask==3.0.3\n",
            'app.py' => "from flask import Flask\n\napp = Flask(__name__)\n\n\n@app.get(\"/\")\ndef index():\n    return \"<h1>Running in your DevSpace cloud workspace.</h1>\"\n\n\nif __name__ == \"__main__\":\n    app.run(host=\"0.0.0.0\", port=8000)\n",
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function java(string $name, string $readme): array
    {
        return [
            'README.md' => $readme,
            'pom.xml' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<project xmlns=\"http://maven.apache.org/POM/4.0.0\" xmlns:xsi=\"http://www.w3.org/2001/XMLSchema-instance\" xsi:schemaLocation=\"http://maven.apache.org/POM/4.0.0 http://maven.apache.org/xsd/maven-4.0.0.xsd\">\n  <modelVersion>4.0.0</modelVersion>\n  <groupId>dev.devspace</groupId>\n  <artifactId>".strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name))."</artifactId>\n  <version>1.0.0</version>\n  <properties><maven.compiler.source>21</maven.compiler.source><maven.compiler.target>21</maven.compiler.target></properties>\n</project>\n",
            'src/main/java/App.java' => "public class App {\n    public static void main(String[] args) {\n        System.out.println(\"Running in your DevSpace cloud workspace.\");\n    }\n}\n",
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function dotnet(string $name, string $readme): array
    {
        return [
            'README.md' => $readme,
            'Program.cs' => "var builder = WebApplication.CreateBuilder(args);\nvar app = builder.Build();\n\napp.MapGet(\"/\", () => \"Running in your DevSpace cloud workspace.\");\n\napp.Run();\n",
            'app.csproj' => "<Project Sdk=\"Microsoft.NET.Sdk.Web\">\n  <PropertyGroup>\n    <TargetFramework>net8.0</TargetFramework>\n    <Nullable>enable</Nullable>\n    <ImplicitUsings>enable</ImplicitUsings>\n  </PropertyGroup>\n</Project>\n",
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function html(string $name, string $readme): array
    {
        return [
            'README.md' => $readme,
            'index.html' => "<!doctype html>\n<html lang=\"en\">\n<head>\n  <meta charset=\"utf-8\" />\n  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1\" />\n  <title>{$name}</title>\n  <link rel=\"stylesheet\" href=\"styles.css\" />\n</head>\n<body>\n  <main>\n    <h1>{$name}</h1>\n    <p>Running in your DevSpace cloud workspace.</p>\n  </main>\n  <script src=\"app.js\"></script>\n</body>\n</html>\n",
            'styles.css' => "body { font-family: system-ui, sans-serif; margin: 0; display: grid; place-items: center; min-height: 100vh; background: #fafafa; }\nmain { text-align: center; }\n",
            'app.js' => "console.log('DevSpace workspace ready');\n",
        ];
    }
}
