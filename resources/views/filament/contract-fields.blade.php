@php($service = \App\Services\Sales\ContractDocumentService::class)
<div style="display: grid; gap: 16px; font-size: 14px">
    <p>Поставьте эти поля в свой документ Word. При составлении договора система заменит их данными.</p>
    <dl style="display: grid; grid-template-columns: auto 1fr; gap: 4px 16px">
        @foreach ($service::FIELDS as $field => $label)
            <dt><code>${{ '{'.$field.'}' }}</code></dt><dd>{{ $label }}</dd>
        @endforeach
    </dl>
    @foreach ($service::ROWS as $name => $fields)
        <div>
            <p><b>Таблица «{{ $name }}»</b>: одна строка с полями, она повторится нужное число раз.</p>
            <dl style="display: grid; grid-template-columns: auto 1fr; gap: 4px 16px">
                @foreach ($fields as $field => $label)
                    <dt><code>${{ '{'.$field.'}' }}</code></dt><dd>{{ $label }}</dd>
                @endforeach
            </dl>
        </div>
    @endforeach
</div>
