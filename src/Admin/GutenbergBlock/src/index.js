import { registerBlockType } from '@wordpress/blocks';
import './style.scss';
import Edit from './edit';
import ListingEdit from './listing-edit';

registerBlockType( 'create-block/domain-for-sale-template', {
	edit: Edit,
	save: () => null,
} );

// Registered from the same bundle as the template block: both are enqueued by
// the same editor script, so a second entry point would only mean a second
// build artefact to keep in step.
registerBlockType( 'create-block/domain-for-sale-listing', {
	edit: ListingEdit,
	save: () => null,
} );
