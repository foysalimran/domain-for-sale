import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { ComboboxControl, Notice, PanelBody } from '@wordpress/components';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';



export default function Edit(props) {
	const { attributes, setAttributes } = props;
	const { shortcode, preview } = attributes;
	const [error, setError] = useState(null);
	const postList = confirmation?.shortCodeList || [];
	const externalJS = confirmation?.loadScript;
	const blockProps = useBlockProps();

	// A site with a template per domain has hundreds of these, and a plain
	// dropdown makes finding one a scroll. ComboboxControl is the same control
	// with the list narrowed as you type, so no option carries the "-- Select
	// a template --" placeholder any more: that is the input's own placeholder,
	// and "nothing chosen" is null rather than the '0' the attribute stores.
	const options = useMemo(
		() =>
			postList.map((post) => ({
				label: post.title,
				value: post.id.toString(),
			})),
		[postList]
	);

	const selected = shortcode && shortcode !== '0' ? shortcode : null;

	const onSelect = (newTemplate) => {
		// Clearing the field hands back null; the attribute's empty value is '0'.
		setAttributes({ shortcode: newTemplate || '0' });
		setError(null); // Reset error on new selection
	};

	useEffect(() => {
		let script;

		if (externalJS && shortcode && shortcode !== '0') {
			const timer = setTimeout(() => {
				const existingScript = document.querySelector(`script[src="${externalJS}"]`);
				if (existingScript) {
					document.body.removeChild(existingScript);
				}

				script = document.createElement('script');
				script.src = externalJS;
				script.async = true;
				document.body.appendChild(script);
			}, 1000);

			return () => {
				clearTimeout(timer);
				if (script) {
					document.body.removeChild(script);
				}
			};
		}
	}, [externalJS, shortcode]);

	return (
		<>
			<InspectorControls>
				<PanelBody title={__('Domain For Sale Settings', 'domain-for-sale')}>
					{error ? (
						<Notice status="error" isDismissible={false}>
							{error}
						</Notice>
					) : (
						<ComboboxControl
							__next40pxDefaultSize
							label={__('Select Template', 'domain-for-sale')}
							placeholder={__('Search templates…', 'domain-for-sale')}
							value={selected}
							options={options}
							onChange={onSelect}
						/>
					)}
				</PanelBody>
			</InspectorControls>
			<div {...blockProps}>
				<div className="dfs_editor_template">
					{shortcode && shortcode !== '0' ? (
						<ServerSideRender
							block="create-block/domain-for-sale-template"
							attributes={attributes}
						/>
					) : (
						postList && postList.length > 0 ? (
							<ComboboxControl
								__next40pxDefaultSize
								label={__('Select Template', 'domain-for-sale')}
								placeholder={__('Search templates…', 'domain-for-sale')}
								value={selected}
								options={options}
								onChange={onSelect}
							/>
						) : (
							<div className='dfs_template_placeholder'>
								<div className='dfs_template_placeholder_label'>
									<div className="dashicons dashicons-admin-site"></div>
									<h4>{__('Domain For Sale', 'domain-for-sale')}</h4>
								</div>
								{__('No template shortcode found.', 'domain-for-sale')} <a href={`post-new.php?post_type=dfs_template`} target="_blank" rel="noopener noreferrer">{__('Create a template now!', 'domain-for-sale')}</a>
							</div>
						)
					)}
				</div>
			</div>
		</>
	);
}