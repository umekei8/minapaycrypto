<?php

namespace App\Http\Controllers\Public;

use App\Http\Api\Docs\ApiExamples;
use App\Http\Api\Docs\ApiReference;
use App\Http\Api\Docs\CodeSamples;
use App\Http\Api\OpenApiSpec;
use App\Http\Controllers\Controller;
use App\Services\Webhooks\Events;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Public reference of the merchant API v1: one page (guides, objects, endpoints) plus openapi.json. */
class ApiDocsController extends Controller
{
    /** The pages of the earlier multi-page reference; their addresses now jump to the matching section. */
    public const PAGES = ApiReference::LEGACY;

    /** The same API as an OpenAPI 3.1 document, for code generators, Postman and the SDKs. */
    public function openapi(): JsonResponse
    {
        return response()->json(OpenApiSpec::build(self::base()), 200, ['Access-Control-Allow-Origin' => '*'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /** The real base URL: the API host in production, /api on a shared host (paths start with /v1). */
    public static function base(): string
    {
        return preg_replace('#/v1/rates$#', '', route('api.v1.rates'));
    }

    public function show(?string $page = null): View|RedirectResponse
    {
        if ($page !== null) {
            return redirect()->to(route('docs.api').'#'.self::PAGES[$page], 301);
        }
        $base = self::base();
        $groups = ApiReference::groups();
        foreach ($groups as &$g) {
            foreach ($g['items'] as &$item) {
                $item += self::render($item, $base);
            }
        }
        unset($g, $item);

        return view('docs.api.reference', [
            'groups' => $groups, 'base' => $base, 'apiVersion' => Events::API_VERSION,
            'events' => ApiReference::events(),
        ]);
    }

    /** Code blocks of one item: request samples and the example response, already highlighted. */
    private static function render(array $item, string $base): array
    {
        $blocks = [];
        $json = fn (string $title, mixed $data, ?string $badge = null) => ['title' => $title, 'badge' => $badge,
            'tabs' => ['json' => CodeSamples::highlight(ApiReference::json($data), 'json')], 'raw' => ['json' => ApiReference::json($data)]];
        $tabs = function (string $title, array $codes) {
            $hl = [];
            foreach ($codes as $lang => $code) {
                $hl[$lang] = CodeSamples::highlight($code, $lang === 'json' ? 'json' : 'code');
            }

            return ['title' => $title, 'badge' => null, 'tabs' => $hl, 'raw' => $codes];
        };

        if ($item['kind'] === 'endpoint') {
            $blocks[] = $tabs('リクエスト', CodeSamples::for($item['sample'], $base));
            [$status, $example] = $item['response'];
            $blocks[] = $example === null
                ? ['title' => '応答', 'badge' => (string) $status, 'tabs' => ['text' => e("Content-Type: image/svg+xml\n\n<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 320 320\">…</svg>")], 'raw' => ['text' => '']]
                : $json('応答', ApiExamples::get($example, $base), (string) $status);
        } elseif ($item['kind'] === 'object') {
            $blocks[] = $json('オブジェクトの例', ApiExamples::get($item['example'], $base));
        } else {
            foreach ($item['aside'] as $a) {
                $blocks[] = match (true) {
                    isset($a['sample']) => $tabs($a['title'], CodeSamples::for($a['sample'], $base)),
                    isset($a['json']) => $json($a['title'], $a['json']),
                    isset($a['webhook']) => $tabs($a['title'], self::webhookCode()),
                    default => ['title' => $a['title'], 'badge' => null, 'tabs' => ['text' => e($a['text'])], 'raw' => ['text' => $a['text']]],
                };
            }
        }

        return ['blocks' => $blocks];
    }

    private static function webhookCode(): array
    {
        return [
            'php' => "use MinaPay\\Webhook;\nuse MinaPay\\SignatureException;\n\n\$payload = file_get_contents('php://input');\ntry {\n    \$event = Webhook::constructEvent(\n        \$payload,\n        \$_SERVER['HTTP_MINAPAY_SIGNATURE'] ?? '',\n        getenv('MINAPAY_WEBHOOK_SECRET'),\n    );\n} catch (SignatureException \$e) {\n    http_response_code(400);\n    exit;\n}\nif (\$event['type'] === 'payment.confirmed') {\n    \$payment = \$event['data']['object'];\n}\nhttp_response_code(200);",
            'node' => "import express from 'express';\nimport { Webhook } from '@minapay/minapay';\n\napp.post('/webhooks/minapay', express.raw({ type: 'application/json' }), (req, res) => {\n  let event;\n  try {\n    event = Webhook.constructEvent(req.body, req.get('MinaPay-Signature'), process.env.MINAPAY_WEBHOOK_SECRET);\n  } catch (e) {\n    return res.status(400).end();\n  }\n  if (event.type === 'payment.confirmed') {\n    const payment = event.data.object;\n  }\n  res.status(200).end();\n});",
        ];
    }
}
