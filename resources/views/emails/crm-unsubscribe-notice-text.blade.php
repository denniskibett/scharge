{{ $company->name }}{{ $email ? ' ('.$email.')' : '' }} unsubscribed from scharge emails.

They pressed Unsubscribe in one of our emails, so campaigns, follow-ups and resends skip them now. Please do not email them again; call only if they asked for it.

---
Company in the CRM: {{ route('crm.companies.show', $company->id) }}
