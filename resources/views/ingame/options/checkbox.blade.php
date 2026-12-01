<label class="styled textBeefy" for="{{ $field }}">{{ __('t_ingame.options.' . $label) }}</label>
<div class="thefield">
    <input type="hidden" name="{{ $field }}" value="0">
    <input type="checkbox" id="{{ $field }}" name="{{ $field }}" value="1" @checked((bool) old($field, $checked))>
</div>
