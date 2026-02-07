/* global wp */
(function( wp ) {
    'use strict';

    // Bail early if block editor is not available (safety guard).
    if ( typeof wp === 'undefined' || ! wp.blocks || ! wp.element ) {
        return;
    }

    const { registerBlockType } = wp.blocks;
    const { __ } = wp.i18n;
    const { PanelBody, TextControl, Button } = wp.components;

    // Support both modern and slightly older WP (blockEditor vs editor).
    const blockEditor = wp.blockEditor || wp.editor;
    if ( ! blockEditor ) {
        return;
    }
    const { InspectorControls, useBlockProps } = blockEditor;

    const el = wp.element.createElement;
    const Fragment = wp.element.Fragment;

    /* ---------- FAQ ---------- */
    registerBlockType( 'ranklite/faq', {
        edit: ( props ) => {
            const { attributes, setAttributes } = props;
            const { title = '', items = [] } = attributes;

            const addItem = () =>
                setAttributes( { items: [ ...items, { q: '', a: '' } ] } );

            const setQ = ( i, v ) => {
                const copy = items.slice();
                copy[ i ] = { ...copy[ i ], q: v };
                setAttributes( { items: copy } );
            };

            const setA = ( i, v ) => {
                const copy = items.slice();
                copy[ i ] = { ...copy[ i ], a: v };
                setAttributes( { items: copy } );
            };

            const remove = ( i ) => {
                const copy = items.slice();
                copy.splice( i, 1 );
                setAttributes( { items: copy } );
            };

            return el(
                Fragment,
                {},
                el(
                    InspectorControls,
                    {},
                    el(
                        PanelBody,
                        { title: __( 'FAQ Settings', 'ranklite' ) },
                        el( TextControl, {
                            label: __( 'Optional title', 'ranklite' ),
                            value: title,
                            onChange: ( v ) => setAttributes( { title: v } ),
                        } ),
                        el(
                            Button,
                            { isPrimary: true, onClick: addItem },
                            __( 'Add Q&A', 'ranklite' )
                        )
                    )
                ),
                el(
                    'div',
                    useBlockProps( { className: 'ranklite-faq-editor' } ),
                    items.length
                        ? items.map( ( it, i ) =>
                            el(
                                'div',
                                {
                                    key: i,
                                    style: {
                                        border: '1px solid #ddd',
                                        padding: '8px',
                                        marginBottom: '8px',
                                    },
                                },
                                el( TextControl, {
                                    label: __( 'Question', 'ranklite' ),
                                    value: it.q,
                                    onChange: ( v ) => setQ( i, v ),
                                } ),
                                el( TextControl, {
                                    label: __( 'Answer', 'ranklite' ),
                                    value: it.a,
                                    onChange: ( v ) => setA( i, v ),
                                } ),
                                el(
                                    Button,
                                    {
                                        isDestructive: true,
                                        onClick: () => remove( i ),
                                    },
                                    __( 'Remove', 'ranklite' )
                                )
                            )
                        )
                        : el(
                            'p',
                            {},
                            __( 'No Q&A added yet. Use "Add Q&A".', 'ranklite' )
                        )
                )
            );
        },
        save: () => null, // schema output handled in PHP.
    } );

    /* ---------- HowTo ---------- */
    registerBlockType( 'ranklite/howto', {
        edit: ( props ) => {
            const { attributes, setAttributes } = props;
            const {
                name = '',
                steps = [],
                totalTime = '',
                tool = '',
                supply = '',
            } = attributes;

            const addStep = () =>
                setAttributes( {
                    steps: [ ...steps, { name: '', text: '' } ],
                } );

            const setStepName = ( i, v ) => {
                const c = steps.slice();
                c[ i ] = { ...c[ i ], name: v };
                setAttributes( { steps: c } );
            };

            const setStepText = ( i, v ) => {
                const c = steps.slice();
                c[ i ] = { ...c[ i ], text: v };
                setAttributes( { steps: c } );
            };

            const remove = ( i ) => {
                const c = steps.slice();
                c.splice( i, 1 );
                setAttributes( { steps: c } );
            };

            return el(
                Fragment,
                {},
                el(
                    InspectorControls,
                    {},
                    el(
                        PanelBody,
                        { title: __( 'HowTo Settings', 'ranklite' ) },
                        el( TextControl, {
                            label: __(
                                'Name (What is this HowTo?)',
                                'ranklite'
                            ),
                            value: name,
                            onChange: ( v ) => setAttributes( { name: v } ),
                        } ),
                        el( TextControl, {
                            label: __(
                                'Total Time (ISO 8601, e.g. PT30M)',
                                'ranklite'
                            ),
                            value: totalTime,
                            onChange: ( v ) =>
                                setAttributes( { totalTime: v } ),
                        } ),
                        el( TextControl, {
                            label: __( 'Tool (optional)', 'ranklite' ),
                            value: tool,
                            onChange: ( v ) =>
                                setAttributes( { tool: v } ),
                        } ),
                        el( TextControl, {
                            label: __( 'Supply (optional)', 'ranklite' ),
                            value: supply,
                            onChange: ( v ) =>
                                setAttributes( { supply: v } ),
                        } ),
                        el(
                            Button,
                            { isPrimary: true, onClick: addStep },
                            __( 'Add Step', 'ranklite' )
                        )
                    )
                ),
                el(
                    'div',
                    useBlockProps( { className: 'ranklite-howto-editor' } ),
                    steps.length
                        ? steps.map( ( st, i ) =>
                            el(
                                'div',
                                {
                                    key: i,
                                    style: {
                                        border: '1px solid #ddd',
                                        padding: '8px',
                                        marginBottom: '8px',
                                    },
                                },
                                el( TextControl, {
                                    label: __( 'Step name', 'ranklite' ),
                                    value: st.name,
                                    onChange: ( v ) =>
                                        setStepName( i, v ),
                                } ),
                                el( TextControl, {
                                    label: __( 'Step text', 'ranklite' ),
                                    value: st.text,
                                    onChange: ( v ) =>
                                        setStepText( i, v ),
                                } ),
                                el(
                                    Button,
                                    {
                                        isDestructive: true,
                                        onClick: () => remove( i ),
                                    },
                                    __( 'Remove step', 'ranklite' )
                                )
                            )
                        )
                        : el(
                            'p',
                            {},
                            __( 'No steps yet. Use "Add Step".', 'ranklite' )
                        )
                )
            );
        },
        save: () => null, // schema output handled in PHP.
    } );

})( window.wp );
