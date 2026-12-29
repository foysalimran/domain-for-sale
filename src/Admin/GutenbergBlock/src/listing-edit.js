import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { Notice, PanelBody } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
const { SelectControl } = wp.components;

/**
 * Load a front-end script into the editor's own document, once.
 *
 * Every Edit that asks for the same URL shares one promise, so two listing
 * blocks on a page do not fetch — or re-execute — the same file twice.
 *
 * @param {string} src Script URL.
 * @return {Promise} Resolves once the script has run (or failed to load).
 */
const loaded = {};
function loadScriptOnce(src) {
	if (!src) {
		return Promise.resolve();
	}

	if (!loaded[src]) {
		loaded[src] = new Promise((resolve) => {
			if (document.querySelector(`script[data-dfs-src="${src}"]`)) {
				resolve();
				return;
			}

			const script = document.createElement('script');
			script.src = src;
			script.async = true;
			script.setAttribute('data-dfs-src', src);
			// Resolving on error too: a missing listing script leaves the
			// preview inert, which is the old behaviour, rather than hanging
			// every later block on a promise that never settles.
			script.onload = resolve;
			script.onerror = resolve;
			document.body.appendChild(script);
		});
	}

	return loaded[src];
}

/**
 * Editor for the Domain Listing block.
 *
 * The same shape as the template block's Edit, but pointed at the listings
 * catalogue: it picks from `listingList` rather than `shortCodeList`, and its
 * empty state sends you to a new listing rather than a new template.
 */
export default function ListingEdit(props) {
	const { attributes, setAttributes } = props;
	const { shortcode } = attributes;
	const [error, setError] = useState(null);
	const listingList = confirmation?.listingList || [];
	const externalJS = confirmation?.loadScript;
	const listingJS = confirmation?.listingScript;
	const createLink = confirmation?.listingLink || 'post-new.php?post_type=domain_listing';
	const blockProps = useBlockProps();
	const previewRef = useRef(null);

	// The listing's search, sorting and pagination are driven by the
	// front-end scripts, so the preview needs them for the same reason the
	// template block does — without them the rendered markup is inert.
	//
	// Two things made the preview's controls dead while the front end worked:
	// only the form script was ever injected (the listing has its own file),
	// and ServerSideRender prints its markup asynchronously — and re-prints it
	// on every attribute change — so a script that wires listings once at load
	// always ran against a preview that was not there yet. Hence the observer
	// below: whatever ServerSideRender swaps in gets wired after it lands.
	useEffect(() => {
		if (!shortcode || shortcode === '0') {
			return undefined;
		}

		let cancelled = false;
		let observer;
		let timer;

		const hydrate = () => {
			const node = previewRef.current;
			if (!node || typeof window.dfsListingInit !== 'function') {
				return;
			}
			// Already-wired listings are skipped inside dfsListingInit, so
			// calling this on every mutation costs nothing after the first.
			window.dfsListingInit(node);
		};

		Promise.all([loadScriptOnce(externalJS), loadScriptOnce(listingJS)]).then(() => {
			if (cancelled || !previewRef.current) {
				return;
			}

			hydrate();

			observer = new window.MutationObserver(() => {
				clearTimeout(timer);
				timer = setTimeout(hydrate, 50);
			});
			observer.observe(previewRef.current, { childList: true, subtree: true });
		});

		return () => {
			cancelled = true;
			clearTimeout(timer);
			if (observer) {
				observer.disconnect();
			}
		};
	}, [externalJS, listingJS, shortcode]);

	const options = [
		{
			label: __('-- Select a listing --', 'domain-for-sale'),
			value: '0',
		},
		...listingList.map((listing) => ({
			label: listing.title,
			value: listing.id.toString(),
		})),
	];

	const onSelect = (newListing) => {
		setAttributes({ shortcode: newListing });
		setError(null);
	};

	return (
		<>
			<InspectorControls>
				<PanelBody title={__('Domain Listing Settings', 'domain-for-sale')}>
					{error ? (
						<Notice status="error" isDismissible={false}>
							{error}
						</Notice>
					) : (
						<SelectControl
							label={__('Select Listing', 'domain-for-sale')}
							value={shortcode || '0'}
							options={options}
							onChange={onSelect}
						/>
					)}
				</PanelBody>
			</InspectorControls>
			<div {...blockProps}>
				<div className="dfs_editor_template" ref={previewRef}>
					{shortcode && shortcode !== '0' ? (
						<ServerSideRender
							block="create-block/domain-for-sale-listing"
							attributes={attributes}
						/>
					) : listingList && listingList.length > 0 ? (
						<SelectControl
							label={__('Select Listing', 'domain-for-sale')}
							value={shortcode || '0'}
							options={options}
							onChange={onSelect}
						/>
					) : (
						<div className="dfs_template_placeholder">
							<div className="dfs_template_placeholder_label">
								<div className="dashicons dashicons-list-view"></div>
								<h4>{__('Domain Listing', 'domain-for-sale')}</h4>
							</div>
							{__('No listing found.', 'domain-for-sale')}{' '}
							<a href={createLink} target="_blank" rel="noopener noreferrer">
								{__('Create a listing now!', 'domain-for-sale')}
							</a>
						</div>
					)}
				</div>
			</div>
		</>
	);
}
