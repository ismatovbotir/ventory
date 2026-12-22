@php($st = $agreement->status())
<span class="badge {{ ['active' => 'b-grn', 'soon' => 'b-amb', 'later' => 'b-blue', 'ended' => 'b-red', 'disconnected' => 'b-red', 'requested' => 'b-amb', 'offered' => 'b-amb', 'declined' => 'b-red', 'rejected' => 'b-red'][$st] }}">{{ __('agreement.'.$st) }}</span>
