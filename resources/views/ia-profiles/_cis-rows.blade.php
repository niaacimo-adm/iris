{{-- A small repeating table of the CIS Profile form. Needs: $name, $columns [key => label], $rows, optional $max, $addLabel. --}}
@php
    $max = $max ?? 30;
    $rows = array_values(is_array($rows ?? null) ? $rows : []);
    $wide = ['label', 'title', 'name', 'schedule', 'years', 'fund', 'position'];
@endphp

<div class="cis-rows" data-cis-rows="{{ $name }}" data-max="{{ $max }}">
    <div class="overflow-x-auto">
        <table class="cis-table">
            <thead>
                <tr>
                    @foreach ($columns as $key => $label)<th>{{ __($label) }}</th>@endforeach
                    <th class="cis-x"></th>
                </tr>
            </thead>
            <tbody data-cis-body>
                @foreach ($rows as $i => $row)
                    <tr>
                        @foreach ($columns as $key => $label)
                            <td><input class="ia-input" name="{{ $name }}[{{ $i }}][{{ $key }}]" value="{{ $row[$key] ?? '' }}" maxlength="120" aria-label="{{ __($label) }}"></td>
                        @endforeach
                        <td class="cis-x"><button type="button" class="cis-del" data-cis-del title="{{ __('Remove this row') }}" aria-label="{{ __('Remove this row') }}">&times;</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <template data-cis-template>
        <tr>
            @foreach ($columns as $key => $label)
                <td><input class="ia-input" name="{{ $name }}[__i__][{{ $key }}]" maxlength="120" aria-label="{{ __($label) }}"></td>
            @endforeach
            <td class="cis-x"><button type="button" class="cis-del" data-cis-del title="{{ __('Remove this row') }}" aria-label="{{ __('Remove this row') }}">&times;</button></td>
        </tr>
    </template>

    <button type="button" class="ut-btn mt-2" data-cis-add>+ {{ $addLabel ?? __('Add row') }}</button>
</div>
