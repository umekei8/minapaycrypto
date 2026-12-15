@php($b = $button ?? null)
<x-field name="title" label="商品名" :required="true" maxlength="100" :value="$b?->title" placeholder="例：オリジナルTシャツ" />
<x-field name="amount_jpy" type="number" label="金額（円・税込）" :required="true" min="1" max="{{ \App\Services\Payments\PaymentService::MAX_AMOUNT_JPY }}" inputmode="numeric" :value="$b?->amount_jpy"
  :hint="$merchant->fee_payer === 'customer' ? 'プラットフォーム利用料はお客様負担の設定です。お客様にはこの金額に利用料（税込）を加えた額が表示されます。' : null" />
<x-select name="display" label="表示方法" :options="\App\Models\PaymentButton::DISPLAYS" :value="$b?->display ?? 'modal'" :required="true" />
<x-field name="return_url" type="url" label="支払い後の戻り先URL（任意）" maxlength="500" :value="$b?->return_url" placeholder="https://" hint="支払いが完了すると、3秒後に自動でこのURLに戻ります（決済ID・状態を payment_id・status として付けます）。戻ってきたことは支払いの証明にはならないので、入金は「取引管理」で確認してください。" />
