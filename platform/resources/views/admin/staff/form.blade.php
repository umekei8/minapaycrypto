@php
    $portal = \App\Support\Portal::Admin;
    $isNew = ! $staff->exists;
    $self = ! $isNew && $staff->is(auth('admin')->user());
@endphp
<x-app :portal="$portal" :title="$isNew ? '担当者を追加' : '担当者の編集'" :crumbs="[['担当者管理', route('admin.staff.index')]]">
  <div class="card">
    <form class="form" method="post" action="{{ $isNew ? route('admin.staff.store') : route('admin.staff.update', $staff) }}" @unless($isNew) data-confirm="担当者情報の変更" @endunless style="max-width:520px">
      @csrf @unless($isNew) @method('PUT') @endunless
      <x-field name="name" label="氏名" :required="true" :value="$staff->name" />
      @if ($isNew)
        <x-field name="email" label="メールアドレス" type="email" :required="true" hint="パスワード設定の案内メールをこのアドレスに送ります（有効期限72時間）。" />
      @else
        <div class="f"><label>メールアドレス</label><input type="email" value="{{ $staff->email }}" readonly></div>
      @endif
      <div class="f">
        <label for="f-role">権限 <span class="req">*</span></label>
        <select id="f-role" name="role" @disabled($self)>
          @foreach (\App\Models\AdminUser::ROLES as $key => [$label, $desc])
            <option value="{{ $key }}" @selected(old('role', $staff->role) === $key)>{{ $label }}（{{ $desc }}）</option>
          @endforeach
        </select>
        @if ($self)<input type="hidden" name="role" value="{{ $staff->role }}"><div class="hint">自分自身の権限は変更できません。</div>@endif
        @error('role')<div class="err">{{ $message }}</div>@enderror
      </div>
      @unless ($isNew)
        <div class="f">
          <label for="f-status">状態</label>
          <select id="f-status" name="status" @disabled($self)>
            <option value="active" @selected(old('status', $staff->status) === 'active')>有効</option>
            <option value="suspended" @selected(old('status', $staff->status) === 'suspended')>停止（ログインできなくなります）</option>
          </select>
          @if ($self)<input type="hidden" name="status" value="{{ $staff->status }}">@endif
        </div>
      @endunless
      <div class="row"><button class="btn p" type="submit">{{ $isNew ? '追加して案内メールを送る' : '保存する' }}</button><a class="btn" href="{{ route('admin.staff.index') }}">戻る</a></div>
    </form>
  </div>

  @unless ($isNew)
    <div class="card">
      <h3>ログインのサポート</h3>
      <dl class="kv"><dt>最終ログイン</dt><dd>{{ $staff->last_login_at?->format('Y-m-d H:i') ?? '未ログイン' }}</dd><dt>2段階認証</dt><dd>{{ $usesTotp ? '認証アプリ' : ($staff->twoFactorOff() ? 'オフ' : 'メール') }}</dd></dl>
      <div class="row" style="margin-top:12px">
        <form method="post" action="{{ route('admin.staff.invitation', $staff) }}" data-confirm="パスワード設定メールの再送">@csrf<button class="btn" type="submit">パスワード設定メールを再送</button></form>
        @if ($usesTotp && ! $self)
          <form method="post" action="{{ route('admin.staff.two-factor-reset', $staff) }}" data-confirm="2段階認証をメール方式に戻す" data-danger data-reason>@csrf<button class="btn o" type="submit">2段階認証をメール方式に戻す</button></form>
        @endif
      </div>
      @error('reason')<div class="alert err" style="margin-top:12px">{{ $message }}</div>@enderror
      <p class="hint" style="margin-bottom:0">2段階認証のリセットは、電話などで本人確認をしてから行ってください。本人にメールで通知し、操作ログに記録します。</p>
    </div>
  @endunless
</x-app>
