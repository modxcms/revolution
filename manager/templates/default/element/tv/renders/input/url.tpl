<select id="tv{$tv->id}_prefix" name="tv{$tv->id}_prefix" onchange="MODx.fireResourceFormChange();">
    {foreach from=$urls item=url}
        <option value="{$url}" {if $url == $selected|default}selected="selected"{/if}>{$url}</option>
    {/foreach}
</select>

<input id="tv{$tv->id}" name="tv{$tv->id}"
    type="text"
    value="{$tv->get('processedValue')}"
    onchange="MODx.fireResourceFormChange();"
    class="textfield x-form-text x-form-field"
    style="width: 283px;"
/>

<script>
// <![CDATA[
document.getElementById('tv{$tv->id}').setAttribute('autocomplete', globalAutoCompleteSetting);
Ext.onReady(function() {
    MODx.makeDroppable(Ext.get('tv{$tv->id}'));
    const protocols = MODx.load({
        xtype: 'combo'
        ,transform: 'tv{$tv->id}_prefix'
        ,id: 'tv{$tv->id}_prefix'
        ,triggerAction: 'all'
        ,maxHeight: 300
        ,typeAhead: false
        ,forceSelection: false
        ,allowBlank: true
        ,msgTarget: 'under'
        ,listeners: {
            select: { 
                fn: function(cmp, record, index) {
                    const
                        urlField = Ext.getCmp('modx-panel-resource').getForm().findField('tv{$tv->id}'),
                        urlValue = urlField?.getValue()
                    ;
                    if (urlField && urlValue && urlValue.indexOf(':') !== -1) {
                        const newUrl = urlValue.replace(/^([a-z][a-z]+)(:)(\/\/)?/i, '');
                        urlField.setValue(newUrl);
                    }
                    if (cmp.isDirty()) {
                        /** @todo: This should really be more nuanced, as once this triggers dirty on the form, it does not get reset if changing the protocol field back to its original value */
                        MODx.fireResourceFormChange(cmp);
                    }
                },
                scope: this
            }
        }
    });
    protocols.wrap.applyStyles({
        display: "inline-block"
    });

    const fld = MODx.load({
        xtype: 'textfield'
        ,itemId: 'tv{$tv->id}'
        ,applyTo: 'tv{$tv->id}'
        ,enableKeyEvents: true
        ,msgTarget: 'under'
        ,allowBlank: {if $params.allowBlank == 1 || $params.allowBlank == 'true'}true{else}false{/if}
        ,listeners: {
            keydown: {
                fn: MODx.fireResourceFormChange,
                scope: this
            },
            change: {
                fn: function(cmp, newValue, oldValue) {
                    const
                        protocolField = Ext.getCmp('tv{$tv->id}_prefix'),
                        protocolValue = protocolField?.getValue(),
                        protocolEmptyValue = '--',
                        protocols = protocolField?.getStore().data.keys.filter(key => key !== protocolEmptyValue),
                        urlValue = cmp.getValue()
                    ;
                    if (protocolField && urlValue && urlValue.indexOf(':') !== -1) {
                        const
                            foundProtocol = urlValue.match(/^([a-z][a-z]+)(:)(\/\/)?/i),
                            protocol = foundProtocol ? foundProtocol[0].toLowerCase() : null
                        ;
                        if (protocol) {
                            if (protocols.includes(protocol)) {
                                protocolField.setValue(protocol);
                                // Note we're wanting to replace the unchanged found protocol (foundProtocol[0])
                                cmp.setValue(urlValue.replace(foundProtocol[0], ''));
                            } else {
                                protocolField.setValue(protocolEmptyValue);
                            }
                        }
                    } else if (Ext.isEmpty(urlValue)) {
                        protocolField.setValue(protocolEmptyValue);
                    }
                    MODx.fireResourceFormChange(cmp, newValue, oldValue);
                },
                scope: this
            }
        }
    });
    MODx.makeDroppable(fld);
    Ext.getCmp('modx-panel-resource').getForm().add(fld);
});
// ]]>
</script>
