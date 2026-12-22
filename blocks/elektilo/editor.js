( function ( wp ) {
	wp.blocks.registerBlockType( 'plogins/elektilo', {
		edit: function () {
			return wp.element.createElement(
				'div',
				wp.blockEditor.useBlockProps(),
				wp.element.createElement( wp.serverSideRender, { block: 'plogins/elektilo' } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
