{{-- "Show on Marketplace" on a Model catalog or Consumables item. Params: $form (the item or null). --}}
<label class="chk"><input type="checkbox" name="on_market" value="1" @checked(old('on_market', $form?->on_market))> {{ __('Show on Marketplace') }}</label>
<span class="hint">{{ __('Other companies find it by category and ask you for a quote. No price or stock is shown.') }} {{ __(':months months free from your first item, then :fee UZS per month.', ['months' => \App\Services\Marketplace::freeMonths(), 'fee' => number_format(\App\Services\Marketplace::fee(), 0, '.', ' ')]) }}</span>
