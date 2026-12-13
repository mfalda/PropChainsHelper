<?php
/**
 * propChainsHelper SpecialPage for PropChainsHelper extension
 *
 * @file
 * @ingroup Extensions
 */

use MediaWiki\Html\Html;
use MediaWiki\Xml\Xml;

class SpecialPropChainsHelper extends SpecialPage
{
	/** @var string */
	private $category = '';

	/** @var string */
	private $params = '';

	public function __construct()
	{
		parent::__construct( 'propChainsHelper' );
	}

	/**
	 * Show the page to the user
	 *
	 * @param string $sub The subpage string argument (if any).
	 */
	public function execute( $sub )
	{
		$out = $this->getOutput();

		$this->setHeaders();

		$out->setPageTitleMsg( $this->msg( 'special-propChainsHelper-title' ) );
		$out->addWikiMsg( 'special-propChainsHelper-intro' );
		$out->addModules( 'ext.smw.autocomplete.property' );
		$out->addModules( 'ext.propChainsHelper' );

		$this->doSpecialPropChainsHelper( $out );
	}

	/**
	 * Do the actual display and logic of Special:PropChainsHelper.
	 *
	 * @param OutputPage $out
	 */
	function doSpecialPropChainsHelper( $out )
	{
		$request = $this->getRequest();

		$this->category = $request->getText( 'cat' );
		$this->params = $request->getText( 'params' );

		$this->showForm();

		if ( $this->category === '' ) {
			return;
		}

		$elems = array_map( 'trim', explode( ',', $this->params ) );
		$criteria = array_filter( $elems, function ( $x ) {
			return ( strpos( $x, '=' ) > 0 || strpos( $x, '>' ) > 0 || strpos( $x, '<' ) > 0 );
		} );
		$printouts = array_filter( $elems, function ( $x ) {
			return ( !strpos( $x, '=' ) && !strpos( $x, '>' ) && !strpos( $x, '<' ) );
		} );
		$criteria = implode( "\n", $this->completeChains( $this->category, $criteria, true ) );
		$printouts = implode( "\n", $this->completeChains( $this->category, $printouts, false ) );

		// e.g.: Special:Ask?q=[[Category:Experiments]] [[Start date::≥1950]][[Start date::≤1960]]&po=?ID ?Project&p[mainlabel]=ID&eq=yes
		$url = SpecialPage::getTitleFor( 'Ask' )->getLocalURL( [
			'q' => '[[Category:' . $this->category . "]]\n" . $criteria,
			'po' => $printouts,
		] );

		$out->addHTML(
			Html::rawElement( 'p', [],
				Html::element( 'button', [
					'type' => 'button',
					'onclick' => 'window.location.href=' . json_encode( $url ),
				], 'Run query' ) .
				Html::element( 'hr' )
			) .
			Html::element( 'br' ) . 'Criteria: ' . htmlspecialchars( str_replace( "\n", ',', $criteria ) ) .
			Html::element( 'br' ) . 'Printouts: ' . htmlspecialchars( str_replace( "\n", ',', $printouts ) )
		);
	}

	/**
	 * Add chains to items
	 *
	 * @param string $category the category the query starts from
	 * @param string[] $items properties (printouts) or criteria like "Property>=5"
	 * @param bool $crit true if $items are criteria, false if they are printouts
	 * @return string[]
	 */
	function completeChains( $category, $items, $crit )
	{
		global $pchPropLevels, $pchCatLevels, $pchLinkProps;

		$res = [];
		foreach ( $items as $item ) {
			$rest = '';
			if ( $crit ) {
				// split "Property<operator>value" keeping the operator
				$elems = preg_split( '/([<>~!=]+)/', $item, 2, PREG_SPLIT_DELIM_CAPTURE );
				$item = trim( $elems[0] );
				$rest = ( $elems[1] ?? '' ) . ( $elems[2] ?? '' );
				$rest = str_replace( '<=', '≤', $rest );
				$rest = str_replace( '>=', '≥', $rest );
				$rest = str_replace( '<>', '!', $rest );
				$rest = str_replace( '=', '', $rest );
			}
			$item = str_replace( '_', ' ', $item );

			$from = $pchCatLevels[$category] ?? null;
			$pl = $pchPropLevels[$item] ?? null;
			if ( $from === null || $pl === null ) {
				// unknown category or property: leave it unchanged
				$res[] = $crit ? "[[$item::$rest]]" : $item;
				continue;
			}
			$chainNum = $pl[0];
			$to = $pl[1];

			$chains = '';
			if ( $from > $to ) {
				$links = [];
				for ( $i = $from; $i > $to; $i-- ) {
					// the link between level $i - 1 and level $i is stored at index $i - 1
					$links[] = $pchLinkProps[$chainNum][$i - 1] ?? '';
				}
				$chains = implode( '.', $links );
			} elseif ( $from < $to ) {
				$links = [];
				for ( $i = $from; $i < $to; $i++ ) {
					$links[] = '-' . ( $pchLinkProps[$chainNum][$i] ?? '' );
				}
				$chains = implode( '.', $links );
			}
			if ( $chains !== '' && strpos( $item, $chains ) === false ) {
				$item = $chains . '.' . $item;
			}
			$res[] = $crit ? "[[$item::$rest]]" : $item;
		}

		return $res;
	}

	function showForm()
	{
		global $pchDomains;

		$out = $this->getOutput();

		$out->addHTML(
			Xml::openElement(
				'form',
				[
					'id' => 'search',
					'action' => $this->getPageTitle()->getFullURL(),
					'method' => 'post'
				]
			) . "\n" .
			Html::hidden( 'pchDomains', json_encode( $pchDomains ?? [] ), [ 'id' => 'pchDomains' ] ) .
			Html::hidden( 'token', $this->getUser()->getEditToken() )
		);

		$out->addHTML(
			Xml::openElement( 'p' ) .
			Html::label( 'Category ', 'cat', [ 'id' => 'cat-label' ] ) .
			Html::input( 'cat', $this->category, 'text', [ 'id' => 'cat', 'class' => 'awesome', 'size' => 20 ] ) .
			Xml::closeElement( 'p' ) .
			Xml::openElement( 'p' ) .
			Html::label( 'Parameters ', 'params', [ 'id' => 'params-label' ] ) .
			'<br/>' .
			Html::textarea( 'params', $this->params, [ 'id' => 'params', 'rows' => 10, 'cols' => 5 ] ) .
			Xml::closeElement( 'p' ) .
			Html::submitButton( 'Prepare semantic query' ) .
			Xml::closeElement( 'form' )
		);
		$out->addModules( 'ext.propChainsHelper' );
	}

	/**
	 * @inheritDoc
	 */
	protected function getGroupName()
	{
		return 'other';
	}

}
