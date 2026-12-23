@include('errors._page', ['code' => $exception->getStatusCode(),
    'title' => 'ページを表示できません', 'text' => 'このページを表示できませんでした。URLをご確認のうえ、もう一度お試しください。',
    'titleEn' => 'This page cannot be shown', 'textEn' => 'This page could not be shown. Please check the URL and try again.'])
