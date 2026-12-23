@include('errors._page', ['code' => $exception->getStatusCode(), 'retry' => true,
    'title' => 'エラーが発生しました', 'text' => 'システムでエラーが発生しました。お手数ですが、時間をおいてもう一度お試しください。',
    'titleEn' => 'Something went wrong', 'textEn' => 'An error occurred on our side. Please try again later.'])
