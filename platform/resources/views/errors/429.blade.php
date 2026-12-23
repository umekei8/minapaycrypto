@include('errors._page', ['code' => 429, 'retry' => true,
    'title' => 'アクセスが集中しています', 'text' => '短い時間に操作が続いたため、一時的に受け付けを止めています。1分ほど待ってから、もう一度お試しください。',
    'titleEn' => 'Too many requests', 'textEn' => 'Too many requests in a short time. Please wait about a minute and try again.'])
