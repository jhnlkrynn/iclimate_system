<dl class="hmx-numbers" data-heat-map-case-types>
    @foreach ($byType as $type => $count)
        <div><dt>{{ $t('cases.types.'.$type) }}</dt><dd>{{ $count }}</dd></div>
    @endforeach
</dl>
