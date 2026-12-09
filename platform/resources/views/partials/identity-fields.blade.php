{{-- The representative's ID (required) and the registry certificate (optional); same on every registration route. --}}
@php($ID = \App\Support\IdentityDocuments::class)
<x-select name="id_type" label="代表者の本人確認書類の種類" :options="$ID::ID_TYPES" :required="true" />
<x-field name="identity" label="代表者の本人確認書類" type="file" :required="true" accept=".pdf,.jpg,.jpeg,.png"
  hint="運転免許証・パスポート（顔写真のページ）・マイナンバーカード（表面）のいずれか。PDF・JPG・PNG、10MBまで。" />
<x-field name="identity_back" label="本人確認書類の裏面（任意）" type="file" accept=".pdf,.jpg,.jpeg,.png"
  hint="運転免許証の裏面に住所変更などの記載がある場合に添付してください。マイナンバーカードの裏面（個人番号）は送らないでください。" />
<x-field name="registration" label="履歴事項全部証明書（任意）" type="file" accept=".pdf,.jpg,.jpeg,.png"
  hint="任意です（法人の場合）。PDF・JPG・PNG、10MBまで。" />
