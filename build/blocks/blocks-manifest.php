<?php defined( 'ABSPATH' ) || exit;
// This file is generated. Do not modify it manually.
return array(
	'points' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-bridge-to-fluent/points',
		'version' => '0.1.0',
		'title' => 'Points',
		'category' => 'widgets',
		'description' => 'The logged-in member\'s points: balance, rewards to redeem and recent history. Visitors see a link to log in.',
		'keywords' => array(
			'points',
			'rewards',
			'loyalty',
			'coupon'
		),
		'textdomain' => 'flotille-bridge-to-fluent',
		'attributes' => array(
			'showRewards' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showHistory' => array(
				'type' => 'boolean',
				'default' => true
			),
			'historyCount' => array(
				'type' => 'integer',
				'default' => 10
			)
		),
		'supports' => array(
			'html' => false,
			'interactivity' => true,
			'align' => array(
				'wide',
				'full'
			),
			'color' => array(
				'background' => true,
				'text' => true,
				'link' => true
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			)
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'viewScriptModule' => 'file:./view.js',
		'render' => 'file:./render.php'
	)
);
