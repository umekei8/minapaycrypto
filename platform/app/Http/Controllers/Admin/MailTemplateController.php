<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\SystemMail;
use App\Models\AuditLog;
use App\Models\MailTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * メールテンプレート: the operator's wording for the subject, opening and closing paragraphs of
 * each system mail. Tables, buttons and one-time codes stay as built (they carry the data and the
 * security rules: no wallet addresses or bank details in mails). An empty field keeps the built-in text.
 */
class MailTemplateController extends Controller
{
    private const PARTS = ['subject' => '件名', 'intro' => '本文（表の前）', 'outro' => '結び（ボタンの後）'];

    /** @return array<string, class-string<SystemMail>> class basename => class */
    public static function mails(): array
    {
        $out = [];
        foreach (glob(app_path('Mail/*.php')) as $file) {
            $class = 'App\\Mail\\'.basename($file, '.php');
            if (is_subclass_of($class, SystemMail::class) && ! (new \ReflectionClass($class))->isAbstract() && $class::texts()) {
                $out[class_basename($class)] = $class;
            }
        }
        uasort($out, fn ($a, $b) => [$a::RECIPIENT, $a::LABEL] <=> [$b::RECIPIENT, $b::LABEL]);

        return $out;
    }

    public function index(Request $request): View
    {
        return view('admin.mail-templates.index', [
            'mails' => self::mails(),
            'edited' => MailTemplate::where('locale', SystemMail::TEMPLATE_LOCALE)->get()->keyBy(fn ($t) => $t->mail.'/'.$t->variant),
            'canEdit' => $request->user('admin')->hasRole('super', 'admin'),
        ]);
    }

    public function edit(string $mail, string $variant): View
    {
        [$class, $builtIn] = $this->resolve($mail, $variant);
        $t = $this->row($mail, $variant);

        return view('admin.mail-templates.edit', [
            'mail' => $mail, 'variant' => $variant, 'class' => $class, 'builtIn' => $builtIn, 't' => $t,
            'parts' => array_intersect_key(self::PARTS, $builtIn),
        ]);
    }

    public function update(Request $request, string $mail, string $variant): RedirectResponse
    {
        [$class, $builtIn] = $this->resolve($mail, $variant);
        $parts = array_intersect_key(self::PARTS, $builtIn);
        $data = $request->validate(['subject' => ['nullable', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'intro' => ['nullable', 'string', 'max:4000'], 'outro' => ['nullable', 'string', 'max:4000']], [], self::PARTS);

        $values = [];
        foreach (array_keys(self::PARTS) as $part) {
            $text = isset($parts[$part]) ? trim((string) ($data[$part] ?? '')) : '';
            if ($text !== '') {
                $unknown = array_diff($this->placeholdersIn($text), array_keys($class::placeholders()));
                if ($unknown) {
                    throw ValidationException::withMessages([$part => '使えない差し込み項目があります：{'.implode('}、{', $unknown).'}']);
                }
            }
            $same = $part === 'subject' ? $text === ($builtIn[$part] ?? null) : SystemMail::split($text) === ($builtIn[$part] ?? null);
            $values[$part] = $text === '' || $same ? null : ($part === 'subject' ? $text : SystemMail::join(SystemMail::split($text)));
        }

        $row = $this->row($mail, $variant);
        if (array_filter($values, fn ($v) => $v !== null)) {
            $row->fill($values + ['updated_by' => $request->user('admin')->id])->save();
            $message = 'メールの文面を保存しました。次に送るメールから使われます。';
        } else {
            $row->exists && $row->delete();
            $message = '標準の文面に戻しました。';
        }
        AuditLog::record('mail_template.updated', $request->user('admin'), null, null,
            ['mail' => $mail, 'variant' => $variant, 'edited' => array_keys(array_filter($values, fn ($v) => $v !== null))]);

        return redirect()->route('admin.mail-templates.index')->with('status', $message);
    }

    /** @return array{0: class-string<SystemMail>, 1: array} */
    private function resolve(string $mail, string $variant): array
    {
        $class = self::mails()[$mail] ?? abort(404);
        $builtIn = $class::texts()[$variant] ?? abort(404);

        return [$class, array_intersect_key($builtIn, self::PARTS)];
    }

    private function row(string $mail, string $variant): MailTemplate
    {
        return MailTemplate::firstOrNew(['mail' => $mail, 'variant' => $variant, 'locale' => SystemMail::TEMPLATE_LOCALE]);
    }

    private function placeholdersIn(string $text): array
    {
        preg_match_all('/\{([^{}\s]+)\}/u', $text, $m);

        return array_unique($m[1]);
    }
}
