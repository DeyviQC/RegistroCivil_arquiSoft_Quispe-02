{{-- Floating WhatsApp help button on the public pages, when the municipality configured a valid number. Not on the
     tracking page: there the request's own WhatsApp button appears only after the payment is confirmed. --}}
@php
$contactoBurbuja = config('portal.whatsapp_contacto');
$numeroBurbuja = is_string($contactoBurbuja) && preg_match('/^\+?[\d\s()-]+$/D', $contactoBurbuja) ? preg_replace('/\D/', '', $contactoBurbuja) : '';
@endphp
@if(! request()->routeIs('portal.estado') && preg_match('/^[1-9]\d{7,14}$/D', $numeroBurbuja))
<a href="https://wa.me/{{ $numeroBurbuja }}?text={{ rawurlencode('Hola, necesito orientación sobre un trámite de Registro Civil.') }}" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer" class="burbuja-whatsapp" aria-label="Escribir a Registro Civil por WhatsApp (se abre en otra pestaña)" title="¿Dudas? Escríbenos por WhatsApp"><i class="bi bi-whatsapp" aria-hidden="true"></i></a>
@endif
