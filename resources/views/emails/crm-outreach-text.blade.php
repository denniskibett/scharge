{!! \App\Modules\CRM\Support\EmailBody::toText($body) !!}

--
@if (! empty($unsubscribeUrl))
Don't want these emails? Unsubscribe: {!! $unsubscribeUrl !!}
@endif
{!! $optOut !!}
