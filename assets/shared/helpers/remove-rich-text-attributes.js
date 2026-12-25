/**
 * Remove the attributes the rich text editor uses internally, like `data-disable-rich-text-onerror`, which kses allows
 * and the editor would turn into event handlers.
 *
 * @param {string} html HTML to clean.
 *
 * @return {string} The cleaned HTML.
 */
export const removeRichTextAttributes = ( html ) => {
	const { body } = document.implementation.createHTMLDocument( '' );
	body.innerHTML = html;

	body.querySelectorAll( '*' ).forEach( ( element ) =>
		element
			.getAttributeNames()
			.filter( ( name ) => /^data-(disable-)?rich-text-/.test( name ) )
			.forEach( ( name ) => element.removeAttribute( name ) )
	);

	return body.innerHTML;
};
