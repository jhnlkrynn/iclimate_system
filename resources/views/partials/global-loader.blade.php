{{-- iClimate global loading overlay: one component for every page and role (see public/js/iclimate-loader.js).
     TC-PER-002 (2026-12-07): written into the page instead of two extra files. The script was parser-blocking in
     <head>, so on Slow 3G the page waited a full extra round trip (2 s) for it. --}}
<style>{!! @file_get_contents(public_path('css/iclimate-loader.css')) !!}</style>
<script @nonce>{!! @file_get_contents(public_path('js/iclimate-loader.js')) !!}</script>
