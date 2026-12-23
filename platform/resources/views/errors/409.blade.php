{{-- 409 Conflict: the record changed between loading the page and pressing a button. --}}
@include('errors._page', ['code' => 409, 'alwaysBack' => true,
    'title' => '操作できませんでした', 'text' => '状態が変わったため、この操作はできませんでした。画面を更新して、最新の状態をご確認ください。',
    'titleEn' => 'The action could not be done', 'textEn' => 'The status has changed, so this action could not be done. Please reload the page to see the latest status.'])
