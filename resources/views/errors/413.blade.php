@php
    $code = '413';
    $title = 'File Too Large';
    $message = $message ?? 'The file is too large. Choose a smaller file and try again.';
@endphp
@include('errors.minimal')
