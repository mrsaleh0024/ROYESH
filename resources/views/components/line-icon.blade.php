@props(['name' => 'leaf'])
@php($file = match($name) { 'greenhouse' => 'warehouse', 'clipboard' => 'clipboard-check', default => in_array($name, ['menu','x','panel-right-close','layout-dashboard','clipboard-check','layers','user','users','leaf','sprout','log-out','chevron-left','arrow-left','calendar-days','warehouse','bot','database','sliders-horizontal'], true) ? $name : 'leaf' })
<span {{ $attributes->class(['line-icon']) }} aria-hidden="true" style="--icon-url: url('{{ asset('icons/'.$file.'.svg') }}')"></span>
