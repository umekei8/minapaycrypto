<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Inquiry;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** お問い合わせ: inquiries from the corporate site's contact forms (also mailed to the support address). */
class InquiryController extends Controller
{
    public function index(Request $request): View
    {
        $kind = array_key_exists((string) $request->query('kind'), Inquiry::KINDS) ? $request->query('kind') : null;
        $q = trim((string) $request->query('q'));
        $like = '%'.addcslashes($q, '%_\\').'%';
        $items = Inquiry::query()
            ->when($kind, fn ($w) => $w->where('kind', $kind))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('company', 'like', $like)->orWhere('name', 'like', $like)
                ->orWhere('email', 'like', $like)->orWhere('message', 'like', $like)))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return view('admin.inquiries.index', ['items' => $items, 'kind' => $kind, 'q' => $q]);
    }
}
