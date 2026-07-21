(function (blocks, editor, components, compose, hooks, element) {
    var el = element.createElement;
    var Fragment = element.Fragment;
    var useState = element.useState; 
    var useEffect = element.useEffect; // Added for global event listening
    var addFilter = hooks.addFilter;
    var InspectorControls = editor.InspectorControls;
    var PanelBody = components.PanelBody;
    var TextControl = components.TextControl;
    var ToggleControl = components.ToggleControl;
    
    var Button = components.Button;
    var Flex = components.Flex;
    var FlexItem = components.FlexItem;
    var BaseControl = components.BaseControl;
    
    var createHigherOrderComponent = compose.createHigherOrderComponent;

    // 1. Add Attribute
    addFilter('blocks.registerBlockType', 'our-shortcodes/block-visibility', function (settings) {
        settings.attributes = Object.assign({}, settings.attributes, {
            visibilityCondition: { type: 'string', default: '' }
        });
        return settings;
    });

    // 2. Add UI
    var withVisibility = createHigherOrderComponent(function (BlockEdit) {
        return function (props) {
            var blockName = props.name;
            var isSelected = props.isSelected;
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;

            var settings = window.jwVisibilitySettings || { mode: 'disabled', blocks: [] };

            // Local state tracks allowed blocks
            var [allowedBlocks, setAllowedBlocks] = useState(settings.blocks);
            var [isUpdating, setIsUpdating] = useState(false);

            // --- NEW: Global Sync Logic ---
            // Listen for a custom event so that when one block of this type is enabled,
            // all other blocks on the same page "wake up" and show the condition field.
            useEffect(function() {
                var syncSettings = function(e) {
                    if (e.detail && e.detail.blocks) {
                        setAllowedBlocks(e.detail.blocks);
                    }
                };
                window.addEventListener('jw-os-visibility-updated', syncSettings);
                return function() {
                    window.removeEventListener('jw-os-visibility-updated', syncSettings);
                };
            }, []);
            // ------------------------------

            if (settings.mode === 'disabled') {
                return el(BlockEdit, props);
            }

            var isBlockAllowed = settings.mode === 'all' || allowedBlocks.indexOf(blockName) !== -1;

            var onToggleEnable = function() {
                setIsUpdating(true);
                wp.apiFetch({
                    path: '/jw-os/v1/update-visibility-blocks',
                    method: 'POST',
                    data: { block_name: blockName }
                }).then(function(response) {
                    if (response.success) {
                        // 1. Update the global settings object
                        window.jwVisibilitySettings.blocks = response.blocks;
                        
                        // 2. Broadcast the change to all other block instances on the page
                        window.dispatchEvent(new CustomEvent('jw-os-visibility-updated', { 
                            detail: { blocks: response.blocks } 
                        }));
                    }
                    setIsUpdating(false);
                }).catch(function() {
                    setIsUpdating(false);
                });
            };

            var codeStyle = { 
                fontSize: '11px', 
                background: '#f0f0f0', 
                padding: '2px 4px',
                fontFamily: 'monospace',
                borderRadius: '3px'
            };

            if (settings.mode === 'specific' && !isBlockAllowed) {
                var displayName = blockName.replace('core/', '');
                
                return el(Fragment, {},
                    el(BlockEdit, props),
                    isSelected && el(InspectorControls, {},
                        el(PanelBody, { title: 'Block Visibility' },
                            el(ToggleControl, {
                                label: el('span', {}, 
                                    'Enable for all ', 
                                    el('code', { style: codeStyle }, displayName), 
                                    ' blocks'
                                ),
                                checked: false,
                                disabled: isUpdating,
                                onChange: onToggleEnable
                            })
                        )
                    )
                );
            }

            var helpText = el('div', { style: { marginTop: '10px' } },
                'Examples:',
                el('ul', { style: { listStyleType: 'disc', paddingLeft: '24px', marginTop: '5px' } },
                    el('li', {}, el('code', { style: { ...codeStyle, background: 'transparent' } }, 'logged_in')),
                    el('li', {}, el('code', { style: { ...codeStyle, background: 'transparent' } }, 'role="guest"')),
                    el('li', {}, el('code', { style: { ...codeStyle, background: 'transparent' } }, 'url="privacy-policy"')),
                    el('li', {}, el('code', { style: { ...codeStyle, background: 'transparent' } }, 'ip="1.2.3.4,16.17.18.19"')),
                    el('li', {}, el('code', { style: { ...codeStyle, background: 'transparent' } }, 'wp_is_mobile')),
                    el('li', {}, el('code', { style: { ...codeStyle, background: 'transparent' } }, 'not_role="customer"')),
                    el('li', {}, el('code', { style: { ...codeStyle, background: 'transparent' } }, 'logged_in or url="/"'))
                )
            );

            return el(Fragment, {},
                el(BlockEdit, props),
                isSelected && el(InspectorControls, {},
                    el(PanelBody, { title: 'Block Visibility' },
                        el(BaseControl, { label: '[IF] CONDITION', help: helpText },
                            el(Flex, { align: 'center', gap: 2, style: { marginTop: '8px' } },
                                el(FlexItem, { isBlock: true, style: { flexGrow: 1 } },
                                    el(TextControl, {
                                        value: attributes.visibilityCondition || '',
                                        onChange: function (val) { setAttributes({ visibilityCondition: val }); },
                                        hideLabelFromVision: true,
                                        __nextHasNoMarginBottom: true
                                    })
                                ),
                                el(FlexItem, {},
                                    el(Button, {
                                        icon: 'no-alt',
                                        isSmall: true,
                                        label: 'Clear condition',
                                        variant: 'tertiary',
                                        onClick: function () { setAttributes({ visibilityCondition: '' }); }
                                    })
                                )
                            )
                        )
                    )
                )
            );
        };
    }, 'withVisibility');

    addFilter('editor.BlockEdit', 'our-shortcodes/block-visibility-ui', withVisibility);

})(window.wp.blocks, window.wp.blockEditor, window.wp.components, window.wp.compose, window.wp.hooks, window.wp.element);