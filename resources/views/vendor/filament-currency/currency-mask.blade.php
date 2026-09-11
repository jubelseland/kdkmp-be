@php
    $fieldWrapperView = $getFieldWrapperView();
    $datalistOptions = $getDatalistOptions();
    $extraAlpineAttributes = $getExtraAlpineAttributes();
    $extraAttributeBag = $getExtraAttributeBag();
    $hasInlineLabel = $hasInlineLabel();
    $id = $getId();
    $isConcealed = $isConcealed();
    $isDisabled = $isDisabled();
    $isPasswordRevealable = $isPasswordRevealable();
    $isPrefixInline = $isPrefixInline();
    $isSuffixInline = $isSuffixInline();
    $prefixActions = $getPrefixActions();
    $prefixIcon = $getPrefixIcon();
    $prefixIconColor = $getPrefixIconColor();
    $prefixLabel = $getPrefixLabel();
    $suffixActions = $getSuffixActions();
    $suffixIcon = $getSuffixIcon();
    $suffixIconColor = $getSuffixIconColor();
    $suffixLabel = $getSuffixLabel();
    $statePath = $getStatePath();
    $xmask = "\$money(\$input,'$decimalSeparator','$thousandSeparator',$precision)";
    $xmodel = 'x-model'.($isLive() ? ($isLiveOnBlur() ? '.lazy' : ($isLiveDebounced() ? ('.debounce.'.$getLiveDebounce().'ms') : '')) : '');
    // Alpine $money tidak re-mask saat nilai mengecil; paksa format ulang di Backspace/Delete.
    $remaskOnDelete = "['Backspace','Delete'].includes(\$event.key) && remask()";
    $xdata = <<<JS
    {
        input:\$wire.{$applyStateBindingModifiers("\$entangle('{$statePath}')")},
        masked:'',
        init(){
            this.syncFromInput();
            \$nextTick(() => this.syncFromInput());
            \$watch('masked', (value, oldValue) => this.updateInput(value, oldValue));
            \$watch('input', () => this.syncFromInput());
        },
        normalize(value){
            if (value === undefined || value === null || value === '') {
                return '';
            }

            return value.toString()
                .replaceAll('$thousandSeparator', '')
                .replaceAll('$decimalSeparator', '.');
        },
        formatMoney(raw){
            if (raw === undefined || raw === null || raw === '') {
                return '';
            }

            let value = raw.toString();
            const negative = value.startsWith('-');

            if (negative) {
                value = value.slice(1);
            }

            let [intPart, decPart = ''] = value.split('.');
            intPart = intPart.replace(/^0+(?=\d)/, '') || '0';
            intPart = intPart.replace(/\\B(?=(\\d{3})+(?!\\d))/g, '$thousandSeparator');

            if ($precision > 0) {
                decPart = decPart.padEnd($precision, '0').slice(0, $precision);

                return (negative ? '-' : '') + intPart + '$decimalSeparator' + decPart;
            }

            return (negative ? '-' : '') + intPart;
        },
        syncFromInput(){
            if (this.input === undefined || this.input === null || this.input === '') {
                this.masked = '';

                return;
            }

            const formatted = this.formatMoney(this.normalize(this.input));

            if (this.masked !== formatted) {
                this.masked = formatted;
            }
        },
        remask(){
            this.masked = this.formatMoney(this.normalize(this.\$el.value));
        },
        updateInput(value, oldValue){
            if (this.normalize(value) !== this.normalize(oldValue)) {
                this.input = this.normalize(this.masked);
            }
        }
    }
JS;

    $inputAttributes = $getExtraInputAttributeBag()
        ->merge($extraAlpineAttributes, escape: false)
        ->merge([
            'autocapitalize' => $getAutocapitalize(),
            'autocomplete' => $getAutocomplete(),
            'autofocus' => $isAutofocused(),
            'disabled' => $isDisabled,
            'id' => $id,
            'inlinePrefix' => $isPrefixInline && (count($prefixActions) || $prefixIcon || filled($prefixLabel)),
            'inlineSuffix' => $isSuffixInline && (count($suffixActions) || $suffixIcon || filled($suffixLabel)),
            'inputmode' => $getInputMode(),
            'list' => $datalistOptions ? $id.'-list' : null,
            'max' => (! $isConcealed) ? $getMaxValue() : null,
            'maxlength' => (! $isConcealed) ? $getMaxLength() : null,
            'min' => (! $isConcealed) ? $getMinValue() : null,
            'minlength' => (! $isConcealed) ? $getMinLength() : null,
            'placeholder' => $getPlaceholder(),
            'readonly' => $isReadOnly(),
            'required' => $isRequired() && (! $isConcealed),
            'step' => $getStep(),
            'type' => 'text',
            $xmodel => 'masked',
            'x-data' => $xdata,
            'x-bind:type' => $isPasswordRevealable ? 'isPasswordRevealed ? \'text\' : \'password\'' : null,
            'x-mask:dynamic' => $xmask,
            'x-on:keyup' => $remaskOnDelete,
            'x-on:blur' => 'remask()',
        ], escape: false)
        ->class([
            'fi-revealable' => $isPasswordRevealable,
        ]);
@endphp

{{--
    Override ariaieboy/filament-currency: format ribuan saat load/edit + re-mask Backspace/Delete.
--}}
<x-dynamic-component
        :component="$fieldWrapperView"
        :field="$field"
        :has-inline-label="$hasInlineLabel"
        class="fi-fo-text-input-wrp"
>
    <x-filament::input.wrapper
            :disabled="$isDisabled"
            :inline-prefix="$isPrefixInline"
            :inline-suffix="$isSuffixInline"
            :prefix="$prefixLabel"
            :prefix-actions="$prefixActions"
            :prefix-icon="$prefixIcon"
            :prefix-icon-color="$prefixIconColor"
            :suffix="$suffixLabel"
            :suffix-actions="$suffixActions"
            :suffix-icon="$suffixIcon"
            :suffix-icon-color="$suffixIconColor"
            :valid="! $errors->has($statePath)"
            :attributes="
            \Filament\Support\prepare_inherited_attributes($extraAttributeBag)
                ->class(['fi-fo-text-input'])
        "
    >
        <input
                {{
                    $inputAttributes->class([
                        'fi-input',
                        'fi-input-has-inline-prefix' => $isPrefixInline && (count($prefixActions) || $prefixIcon || filled($prefixLabel)),
                        'fi-input-has-inline-suffix' => $isSuffixInline && (count($suffixActions) || $suffixIcon || filled($suffixLabel)),
                    ])
                }}
        />
    </x-filament::input.wrapper>

    @if ($datalistOptions)
        <datalist id="{{ $id }}-list">
            @foreach ($datalistOptions as $option)
                <option value="{{ $option }}"></option>
            @endforeach
        </datalist>
    @endif
</x-dynamic-component>
