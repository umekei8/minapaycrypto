@php($bank = $bank ?? [])
<div class="sec">
  <x-field name="bank_name" label="金融機関名" :value="$bank['bank'] ?? null" maxlength="50" placeholder="例：みなと銀行" />
  <x-field name="bank_code" label="金融機関コード（4桁）" :value="$bank['bank_code'] ?? null" inputmode="numeric" maxlength="4" />
  <x-field name="bank_branch" label="支店名" :value="$bank['branch'] ?? null" maxlength="50" />
  <x-field name="branch_code" label="支店コード（3桁）" :value="$bank['branch_code'] ?? null" inputmode="numeric" maxlength="3" />
  <x-select name="bank_type" label="口座種別" :options="\App\Models\Agent::BANK_TYPES" :value="$bank['type'] ?? null" />
  <x-field name="bank_number" label="口座番号（7桁）" :value="$bank['number'] ?? null" inputmode="numeric" maxlength="10" />
  <x-field name="bank_holder" label="口座名義（カナ）" :value="$bank['holder'] ?? null" maxlength="60" placeholder="例：カ）ミナトコーヒー" hint="ひらがな・半角カナで入力しても、全角カナに直して登録します。" />
</div>
