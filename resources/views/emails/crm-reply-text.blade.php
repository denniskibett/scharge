{!! \App\Modules\CRM\Support\EmailBody::toText($body) !!}

{!! $manager->name !!}
scharge · https://scharge.sharet.africa
@if (! empty($unsubscribeUrl))

--
Don't want these emails? Unsubscribe: {!! $unsubscribeUrl !!}
@endif
