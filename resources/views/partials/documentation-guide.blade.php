{{-- Guidance under a documentation field. Needs: $field (a key of App\Support\DocumentationGuide::FIELDS). --}}
@php($guide = \App\Support\DocumentationGuide::FIELDS[$field])
<small class="doc-guide">{{ $guide['prompt'] }} Write {{ $guide['min'] }} to {{ $guide['max'] }} characters.</small>
<details class="doc-guide-sample"><summary>See a sample answer</summary><p>{{ $guide['sample'] }}</p></details>
@if(isset($errors) && $errors->has($field))<p class="ui-field-error" role="alert">{{ $errors->first($field) }}</p>@endif
@once<style>.doc-guide{display:block;font-size:14px;color:#52675b;margin-top:4px}.doc-guide-sample{margin-top:4px;font-size:14px}.doc-guide-sample summary{cursor:pointer;color:#087642;font-weight:600;min-height:32px;display:inline-flex;align-items:center}.doc-guide-sample p{margin:4px 0 0;padding:8px 10px;background:#f3f8f5;border-radius:8px;color:#163b2d}</style>@endonce
