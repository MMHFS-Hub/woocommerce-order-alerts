/**
 * The page "Order alerts": rules as sentences, places, and the book of all alerts.
 */
( () => {
	const { apiFetch } = wp;
	const { __, _n, sprintf } = wp.i18n;
	const { words: WORDS, currency, zone, lists } = window.orderAlerts;

	const root = document.getElementById( 'order-alerts' );
	let state = { rules: [], places: {}, ready: [], letters: [] };
	let tab = 'rules';
	/** The rule that is open, as a copy. Nothing is saved before "Save". */
	let draft = null;

	const EVENTS = {
		paid: __( 'an order is paid', 'order-alerts' ),
		failed: __( 'a payment fails', 'order-alerts' ),
		lost: __( 'an order is cancelled or refunded', 'order-alerts' ),
		stock: __( 'a product is almost sold out', 'order-alerts' ),
	};
	const PLACES = {
		slack: 'Slack',
		telegram: 'Telegram',
		webhook: __( 'your own app', 'order-alerts' ),
	};
	/** Each condition with its two ways: it fits, or it does not. */
	const CONDITIONS = {
		total: [ __( 'the total is at least', 'order-alerts' ), __( 'the total is below', 'order-alerts' ) ],
		country: [ __( 'the country is', 'order-alerts' ), __( 'the country is not', 'order-alerts' ) ],
		category: [ __( 'it has something from', 'order-alerts' ), __( 'it has nothing from', 'order-alerts' ) ],
		payment: [ __( 'it is paid with', 'order-alerts' ), __( 'it is not paid with', 'order-alerts' ) ],
		customer: [ __( 'it is the first order of this customer', 'order-alerts' ), __( 'the customer has bought here before', 'order-alerts' ) ],
		note: [ __( 'the customer left a note', 'order-alerts' ), __( 'there is no note', 'order-alerts' ) ],
	};
	const FACTS = {
		order: [ 'number', 'total', 'items', 'customer', 'email', 'phone', 'country', 'payment', 'note', 'status', 'shop' ],
		stock: [ 'product', 'left', 'stock', 'sku', 'shop' ],
	};

	/**
	 * Makes an element. A key that starts with "on" is an event.
	 *
	 * @param {string} tag
	 * @param {Object} props
	 * @param {...any} children
	 */
	function h( tag, props = {}, ...children ) {
		const element = document.createElement( tag );

		for ( const [ key, value ] of Object.entries( props ) ) {
			if ( key.startsWith( 'on' ) ) {
				element.addEventListener( key.slice( 2 ), value );
			} else if ( key in element && key !== 'list' ) {
				element[ key ] = value;
			} else if ( value !== false && value !== undefined ) {
				element.setAttribute( key, value );
			}
		}
		element.append( ...children.flat().filter( ( child ) => child !== null && child !== undefined && child !== false ) );
		return element;
	}

	const button = ( text, onclick, kind = '' ) => h( 'button', { type: 'button', className: `oa-button ${ kind }`, onclick }, text );
	const nameOf = ( list, key ) => ( lists[ list ].find( ( [ one ] ) => one === key ) ?? [ key, key ] )[ 1 ];
	const listing = ( names ) =>
		names.length > 1
			? /* translators: 1: names with commas, 2: the last name */ sprintf( __( '%1$s and %2$s', 'order-alerts' ), names.slice( 0, -1 ).join( ', ' ), names.at( -1 ) )
			: names[ 0 ] ?? '';

	const either = ( names ) =>
		names.length > 1
			? /* translators: 1: names with commas, 2: the last name */ sprintf( __( '%1$s or %2$s', 'order-alerts' ), names.slice( 0, -1 ).join( ', ' ), names.at( -1 ) )
			: names[ 0 ] ?? '';

	/**
	 * Talks to the shop, and shows what goes wrong.
	 *
	 * @param {string}  path
	 * @param {Object=} data
	 */
	async function ask( path, data ) {
		try {
			return await apiFetch( { path: `/order-alerts/v1${ path }`, method: data ? 'POST' : 'GET', data } );
		} catch ( problem ) {
			say( problem.message ?? __( 'The shop does not answer. Please try again.', 'order-alerts' ), true );
			throw problem;
		}
	}

	let timer;
	function say( text, isBad = false ) {
		root.querySelector( '.oa-note' )?.remove();
		root.append( h( 'p', { className: `oa-note ${ isBad ? 'is-bad' : '' }`, role: 'status' }, text ) );
		clearTimeout( timer );
		timer = setTimeout( () => root.querySelector( '.oa-note' )?.remove(), isBad ? 7000 : 2500 );
	}

	async function update( path, data, text ) {
		state = await ask( path, data );
		draft = null;
		show();
		if ( text ) {
			say( text );
		}
	}

	// ------------------------------------------------------------------ rules

	/** @param {Object} condition */
	function conditionText( { what, is, value } ) {
		const text = CONDITIONS[ what ][ is === 'not' ? 1 : 0 ];
		if ( what === 'total' ) {
			return `${ text } ${ currency }${ value }`;
		}
		return lists[ what ] ? `${ text } ${ either( value.map( ( one ) => nameOf( what, one ) ) ) }` : text;
	}

	/** @param {Object} rule */
	function sentence( rule ) {
		const when = [ EVENTS[ rule.event ], ...rule.when.map( conditionText ) ];
		const ready = rule.places.filter( ( place ) => state.ready.includes( place ) );
		return [
			/* translators: %s: one or more conditions */
			sprintf( __( 'When %s,', 'order-alerts' ), listing( when ) ),
			' ',
			ready.length
				? h( 'strong', {}, /* translators: %s: for example "Slack and Telegram" */ sprintf( __( 'tell %s', 'order-alerts' ), listing( ready.map( ( place ) => PLACES[ place ] ) ) ) )
				: h( 'em', {}, __( 'but no place is filled in yet', 'order-alerts' ) ),
			rule.is_loud ? __( ', also at night.', 'order-alerts' ) : '.',
		];
	}

	function toggle( isOn, onchange, label ) {
		return h( 'label', { className: 'oa-switch' }, h( 'input', { type: 'checkbox', checked: isOn, onchange, 'aria-label': label } ), h( 'span' ) );
	}

	/** @param {Object} rule */
	function closedRule( rule ) {
		const open = () => {
			draft = structuredClone( rule );
			show();
		};
		return h(
			'article',
			{ className: `oa-rule ${ rule.is_on ? '' : 'is-off' }` },
			toggle(
				rule.is_on,
				( event ) => {
					const rules = state.rules.map( ( one ) => ( one.id === rule.id ? { ...one, is_on: event.target.checked } : one ) );
					update( '/rules', { rules } );
				},
				rule.name
			),
			h( 'div', { className: 'oa-text' }, h( 'h2', {}, rule.name ), h( 'p', {}, sentence( rule ) ) ),
			button( __( 'Change', 'order-alerts' ), open )
		);
	}

	/** A list to choose from, with a search field. */
	function picker( what, value, onchange ) {
		const label = () => either( value.map( ( one ) => nameOf( what, one ) ) ) || __( 'choose', 'order-alerts' );
		const summary = h( 'summary', {}, label() );
		const rows = lists[ what ].map( ( [ key, name ] ) =>
			h(
				'label',
				{},
				h( 'input', {
					type: 'checkbox',
					checked: value.includes( key ),
					onchange( event ) {
						value = event.target.checked ? [ ...value, key ] : value.filter( ( one ) => one !== key );
						summary.textContent = label();
						onchange( value );
					},
				} ),
				name
			)
		);
		const search = h( 'input', {
			type: 'search',
			placeholder: __( 'Search', 'order-alerts' ),
			oninput: () => rows.forEach( ( row ) => ( row.hidden = ! row.textContent.toLowerCase().includes( search.value.toLowerCase() ) ) ),
		} );
		return h( 'details', { className: 'oa-pick', open: ! value.length }, summary, h( 'div', {}, rows.length > 8 ? search : null, ...rows ) );
	}

	function choice( options, value, onchange ) {
		const select = h( 'select', { onchange: () => onchange( select.value ) }, ...options.map( ( [ key, name ] ) => h( 'option', { value: key }, name ) ) );
		select.value = value;
		return select;
	}

	function openRule() {
		const rule = draft;
		const again = () => show();
		const isStock = rule.event === 'stock';

		const conditions = rule.when.map( ( one, index ) => {
			const change = ( value ) => {
				one.value = value;
				preview();
			};
			return h(
				'li',
				{},
				__( 'and', 'order-alerts' ),
				choice(
					[ [ 'yes', CONDITIONS[ one.what ][ 0 ] ], [ 'not', CONDITIONS[ one.what ][ 1 ] ] ],
					one.is,
					( is ) => {
						one.is = is;
						preview();
					}
				),
				one.what === 'total' &&
					h( 'span', { className: 'oa-money' }, currency, h( 'input', { type: 'number', min: 0, value: one.value, 'aria-label': CONDITIONS.total[ 0 ], oninput: ( event ) => change( Number( event.target.value ) ) } ) ),
				lists[ one.what ] && picker( one.what, one.value, change ),
				h(
					'button',
					{
						type: 'button',
						className: 'oa-remove',
						'aria-label': __( 'Remove this condition', 'order-alerts' ),
						onclick() {
							rule.when.splice( index, 1 );
							again();
						},
					},
					'×'
				)
			);
		} );

		const free = Object.keys( CONDITIONS ).filter( ( what ) => ! rule.when.some( ( one ) => one.what === what ) );
		const add =
			! isStock &&
			free.length > 0 &&
			choice( [ [ '', __( 'Add a condition', 'order-alerts' ) ], ...free.map( ( what ) => [ what, `… ${ CONDITIONS[ what ][ 0 ] }` ] ) ], '', ( what ) => {
				rule.when.push( { what, is: 'yes', value: what === 'total' ? 100 : [] } );
				again();
			} );

		const text = h( 'textarea', {
			rows: 5,
			value: rule.words,
			id: 'oa-words',
			oninput() {
				rule.words = text.value;
				preview();
			},
		} );
		const facts = FACTS[ isStock ? 'stock' : 'order' ].map( ( fact ) =>
			h(
				'button',
				{
					type: 'button',
					onclick() {
						text.setRangeText( `{${ fact }}`, text.selectionStart, text.selectionEnd, 'end' );
						text.focus();
						text.dispatchEvent( new Event( 'input' ) );
					},
				},
				fact
			)
		);

		return h(
			'article',
			{ className: 'oa-rule is-open' },
			h( 'div', { className: 'oa-form' },
				h( 'label', { className: 'oa-name' }, h( 'span', {}, __( 'Name', 'order-alerts' ) ), h( 'input', { type: 'text', value: rule.name, maxLength: 60, oninput: ( event ) => ( rule.name = event.target.value ) } ) ),
				h( 'ul', { className: 'oa-when' },
					h( 'li', {}, __( 'When', 'order-alerts' ),
						choice( Object.entries( EVENTS ), rule.event, ( event ) => {
							if ( rule.words === WORDS[ rule.event ] ) {
								rule.words = WORDS[ event ];
							}
							rule.event = event;
							again();
						} )
					),
					...( isStock ? [] : conditions ),
					add && h( 'li', { className: 'oa-add' }, add )
				),
				h( 'div', { className: 'oa-to' }, __( 'tell', 'order-alerts' ),
					...Object.entries( PLACES ).map( ( [ place, name ] ) =>
						h( 'label', { className: state.ready.includes( place ) ? '' : 'is-empty', title: state.ready.includes( place ) ? '' : __( 'Not filled in yet', 'order-alerts' ) },
							h( 'input', {
								type: 'checkbox',
								checked: rule.places.includes( place ),
								onchange( event ) {
									rule.places = event.target.checked ? [ ...rule.places, place ] : rule.places.filter( ( one ) => one !== place );
								},
							} ),
							name
						)
					)
				),
				h( 'div', { className: 'oa-night' }, __( 'At night', 'order-alerts' ),
					choice( [ [ 'wait', __( 'it waits for the morning', 'order-alerts' ) ], [ 'loud', __( 'it rings all the same', 'order-alerts' ) ] ], rule.is_loud ? 'loud' : 'wait', ( value ) => ( rule.is_loud = value === 'loud' ) )
				),
				h( 'label', { htmlFor: 'oa-words' }, __( 'Words of the message', 'order-alerts' ) ),
				text,
				h( 'div', { className: 'oa-facts' }, ...facts )
			),
			h( 'aside', { className: 'oa-try' }, h( 'p', { className: 'oa-count' } ), h( 'div', { className: 'oa-message' } ) ),
			h( 'footer', {},
				h( 'button', {
					type: 'button',
					className: 'oa-button is-main',
					onclick() {
						const rules = state.rules.some( ( one ) => one.id === rule.id ) ? state.rules.map( ( one ) => ( one.id === rule.id ? rule : one ) ) : [ ...state.rules, rule ];
						rule.name ||= __( 'Rule without a name', 'order-alerts' );
						update( '/rules', { rules }, __( 'Saved', 'order-alerts' ) );
					},
				}, __( 'Save', 'order-alerts' ) ),
				button( __( 'Cancel', 'order-alerts' ), () => {
					draft = null;
					show();
				} ),
				state.rules.some( ( one ) => one.id === rule.id ) &&
					button( __( 'Delete', 'order-alerts' ), () => update( '/rules', { rules: state.rules.filter( ( one ) => one.id !== rule.id ) } ), 'is-quiet' )
			)
		);
	}

	/** Shows what the open rule would have done with the past orders. */
	let wait;
	let number = 0;
	function preview() {
		clearTimeout( wait );
		wait = setTimeout( async () => {
			const mine = ++number;
			const { checked, rings, message } = await ask( '/try', { rule: draft } );
			const count = root.querySelector( '.oa-count' );

			// A slow answer to an older question is not shown any more.
			if ( ! count || mine !== number ) {
				return;
			}
			count.replaceChildren(
				checked
					? /* translators: 1: number of alerts, 2: number of orders */
					  sprintf( _n( 'Of your last %2$d orders, it rings for %1$d.', 'Of your last %2$d orders, it rings for %1$d.', rings, 'order-alerts' ), rings, checked )
					: __( 'This is how it looks:', 'order-alerts' )
			);
			root.querySelector( '.oa-message' ).replaceChildren(
				...( message
					? [ h( 'strong', {}, message.title || '…' ), ...message.lines.map( ( line ) => h( 'span', {}, line ) ), h( 'span', { className: 'oa-link' }, message.link ) ]
					: [ h( 'span', {}, __( 'There is no order yet to show.', 'order-alerts' ) ) ] )
			);
		}, 250 );
	}

	function showRules() {
		const isNew = draft && ! state.rules.some( ( one ) => one.id === draft.id );
		return [
			...state.rules.map( ( rule ) => ( draft?.id === rule.id ? openRule() : closedRule( rule ) ) ),
			isNew ? openRule() : null,
			! draft &&
				button( __( 'New rule', 'order-alerts' ), () => {
					draft = { id: Math.random().toString( 36 ).slice( 2, 10 ), name: '', is_on: true, event: 'paid', when: [ { what: 'total', is: 'yes', value: 100 } ], places: [ ...state.ready ], words: WORDS.paid, is_loud: false };
					show();
				}, 'is-main' ),
		];
	}

	// ----------------------------------------------------------------- places

	function placeCard( place, title, help, fields ) {
		const isReady = state.ready.includes( place );
		const form = h( 'form', {
			className: 'oa-place',
			onsubmit( event ) {
				event.preventDefault();
				const changes = Object.fromEntries( [ ...new FormData( form ) ].filter( ( [ name, value ] ) => value !== state.places[ name ] ) );
				update( '/places', changes, __( 'Saved', 'order-alerts' ) );
			},
		},
			h( 'h2', {}, title ),
			h( 'p', {}, help ),
			...fields.map( ( [ name, label, type = 'text', placeholder = '' ] ) =>
				h( 'label', {}, h( 'span', {}, label ), h( 'input', { name, type, placeholder, value: state.places[ name ] ?? '', autocomplete: 'off', spellcheck: false } ) )
			),
			h( 'div', { className: 'oa-buttons' },
				h( 'button', { type: 'submit', className: 'oa-button is-main' }, __( 'Save', 'order-alerts' ) ),
				isReady &&
					button( __( 'Send a test message', 'order-alerts' ), async () => {
						await ask( `/test/${ place }`, {} );
						say( __( 'Sent. Look if it has arrived.', 'order-alerts' ) );
					} )
			)
		);
		return form;
	}

	function showPlaces() {
		return [
			h( 'div', { className: 'oa-places' },
				placeCard( 'slack', 'Slack', __( 'In Slack, make an app with an incoming webhook, pick a channel and copy the address.', 'order-alerts' ), [
					[ 'slack_url', __( 'Webhook address', 'order-alerts' ), 'text', 'https://hooks.slack.com/…' ],
				] ),
				placeCard( 'telegram', 'Telegram', __( 'Write /newbot to @BotFather in Telegram and copy the token.', 'order-alerts' ), [
					[ 'telegram_token', __( 'Bot token', 'order-alerts' ), 'text', '123456789:ABC-def' ],
					[ 'telegram_chat', __( 'Number of the chat, or the @name of a channel', 'order-alerts' ) ],
				] ),
				placeCard( 'webhook', __( 'Your own app', 'order-alerts' ), __( 'For n8n, Make, Zapier or your own code. With the secret, your app can check that a message comes from this shop.', 'order-alerts' ), [
					[ 'webhook_url', __( 'Address', 'order-alerts' ), 'url', 'https://' ],
					[ 'webhook_secret', __( 'Secret for the X-Signature header', 'order-alerts' ) ],
				] ),
				placeCard( 'night', __( 'Night', 'order-alerts' ),
					/* translators: %s: name of a time zone */
					sprintf( __( 'Alerts wait and come as one message in the morning. The time zone is %s.', 'order-alerts' ), zone ), [
						[ 'night_from', __( 'From', 'order-alerts' ), 'time' ],
						[ 'night_to', __( 'To', 'order-alerts' ), 'time' ],
					] )
			),
		];
	}

	// --------------------------------------------------------------- the book

	const STATES = {
		waits: __( 'Waits', 'order-alerts' ),
		sleeps: __( 'Waits for the morning', 'order-alerts' ),
		goes: __( 'On its way', 'order-alerts' ),
		done: __( 'Arrived', 'order-alerts' ),
		lost: __( 'Did not arrive', 'order-alerts' ),
	};
	const time = new Intl.DateTimeFormat( document.documentElement.lang, { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' } );

	function showBook() {
		if ( ! state.letters.length ) {
			return [ h( 'p', { className: 'oa-empty' }, __( 'No alerts yet. The first paid order will be here.', 'order-alerts' ) ) ];
		}
		return [
			h( 'table', { className: 'oa-book' },
				h( 'thead', {}, h( 'tr', {}, ...[ __( 'Time', 'order-alerts' ), __( 'Message', 'order-alerts' ), __( 'Place', 'order-alerts' ), __( 'State', 'order-alerts' ), '' ].map( ( name ) => h( 'th', {}, name ) ) ) ),
				h( 'tbody', {}, ...state.letters.map( ( letter ) =>
					h( 'tr', {},
						h( 'td', {}, time.format( letter.made * 1000 ) ),
						h( 'td', {}, h( 'strong', {}, letter.title || '…' ), h( 'span', {}, letter.rule ) ),
						h( 'td', {}, PLACES[ letter.place ] ),
						h( 'td', { 'data-state': letter.state }, STATES[ letter.state ], letter.problem && h( 'span', {}, letter.problem ) ),
						h( 'td', {}, [ 'done', 'lost' ].includes( letter.state ) && button( __( 'Send again', 'order-alerts' ), () => update( `/letters/${ letter.id }/again`, {}, __( 'It goes out again', 'order-alerts' ) ) ) )
					)
				) )
			),
			h( 'p', { className: 'oa-small' }, __( 'Lines are thrown away after 30 days.', 'order-alerts' ) ),
		];
	}

	// --------------------------------------------------------------- the page

	const TABS = { rules: [ __( 'Rules', 'order-alerts' ), showRules ], places: [ __( 'Places and night', 'order-alerts' ), showPlaces ], book: [ __( 'All alerts', 'order-alerts' ), showBook ] };

	function show() {
		root.replaceChildren(
			h( 'nav', { className: 'oa-tabs' },
				...Object.entries( TABS ).map( ( [ id, [ name ] ] ) =>
					h( 'button', {
						type: 'button',
						'aria-pressed': String( id === tab ),
						async onclick() {
							tab = id;
							draft = null;
							show();
							state = await ask( '/state' );
							show();
						},
					}, name )
				)
			),
			h( 'div', { className: 'oa-body' }, ...TABS[ tab ][ 1 ]().filter( Boolean ) )
		);
		if ( draft ) {
			preview();
		}
	}

	// A list closes with a click beside it.
	document.addEventListener( 'click', ( event ) => {
		root.querySelectorAll( '.oa-pick[open]' ).forEach( ( list ) => {
			if ( ! list.contains( event.target ) && event.target.isConnected ) {
				list.open = false;
			}
		} );
	} );

	tab = location.hash.slice( 1 ) in TABS ? location.hash.slice( 1 ) : tab;
	ask( '/state' ).then( ( answer ) => {
		state = answer;
		show();
	} );
} )();
