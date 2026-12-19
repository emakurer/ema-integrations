<div class="panel emakurer-status">
    <h3>EMA Kurer</h3>
    {if $emakurer_ready}
        <p class="alert alert-success">EMA Kurer er klar til checkout, når leveringsadressen er på Sjælland.</p>
    {else}
        <p class="alert alert-warning">Indsæt API-nøglen fra <a href="{$emakurer_portal|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">portal.emakurer.dk</a> og en fragtpris, før metoden vises i checkout.</p>
    {/if}
    <p>
        <a class="btn btn-default" href="{$emakurer_test_url|escape:'html':'UTF-8'}">Test forbindelse</a>
    </p>
    <p class="help-block">Kun tørre pakker. Køle- og frostvarer sendes ikke. Dækning: danske postnumre 1000–3699 og 4000–4799, undtagen Bornholm og øer uden bro.</p>
</div>
