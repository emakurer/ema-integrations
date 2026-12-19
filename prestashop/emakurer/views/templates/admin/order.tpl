<div class="panel emakurer-order-panel">
    <div class="panel-heading">EMA Kurer</div>
    <div class="panel-body">
        {if $emakurer_error && !$emakurer_tracking}
            <p class="alert alert-danger">{$emakurer_error|escape:'html':'UTF-8'}</p>
        {/if}
        {if $emakurer_tracking}
            <p><strong>Trackingnummer:</strong> <code>{$emakurer_tracking|escape:'html':'UTF-8'}</code></p>
            {if $emakurer_tracking_url}
                <p><a href="{$emakurer_tracking_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">Spor pakke</a></p>
            {/if}
            <p>
                <a class="btn btn-primary" href="{$emakurer_label_url|escape:'html':'UTF-8'}">Download fragtlabel</a>
            </p>
        {else}
            <p>
                <a class="btn btn-default" href="{$emakurer_create_url|escape:'html':'UTF-8'}">Opret pakke hos EMA Kurer</a>
            </p>
        {/if}
    </div>
</div>
