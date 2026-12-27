<div class="card panel">
  <div class="card-header panel-heading">{$sepordeh_labels.title|escape:'html':'UTF-8'}</div>
  <div class="card-body">
    {foreach $sepordeh_rows as $row}
      {if $row.sandbox}<p class="alert alert-warning">{$sepordeh_labels.test|escape:'html':'UTF-8'}</p>{/if}
      <p>{$sepordeh_labels.tracking|escape:'html':'UTF-8'}: {$row.invoice_id|escape:'html':'UTF-8'}<br>
      {$sepordeh_labels.card|escape:'html':'UTF-8'}: {$row.card|escape:'html':'UTF-8'}<br>
      {$sepordeh_labels.authority|escape:'html':'UTF-8'}: {$row.authority|escape:'html':'UTF-8'}</p>
    {/foreach}
  </div>
</div>
