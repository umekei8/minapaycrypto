@include('errors._page', ['code' => 500, 'retry' => true,
    'title' => 'エラーが発生しました', 'text' => 'システムでエラーが発生しました。お手数ですが、時間をおいてもう一度お試しください。続く場合は運営までお問い合わせください。',
    'titleEn' => 'Something went wrong', 'textEn' => 'An error occurred on our side. Please try again later. If it keeps happening, please contact us.'])
