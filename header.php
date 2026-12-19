<?php
/*
 * header.php
 *
 */

include 'config.php';
include_once __DIR__ . '/lib/asset_url.php';
$utilities_css = asset_url( '/common/css/utilities.css', $common_dir );
$common_css    = asset_url( '/common/css/common.css', $common_dir );
$main_js       = asset_url( 'js/main.js', $common_dir );
$index_css     = asset_url( '/common/css/index.css', $common_dir );

echo<<<HTML
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN"
    "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">

<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="en" lang="en">
<!--
Description   : Website designed and implemented by Dan Zollars 
                and Borries Demeler, 2010

Copyright     : Copyright (c), 2010
                Bioinformatics Core Facility
                Department of Biochemistry
                UTHSCSA
                All Rights Reserved

Website       : http://bioinformatics.uthscsa.edu

Version       : beta

Released      : 8/1/2010

-->

<head>
  <meta http-equiv="content-type" content="text/html; charset=utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>UltraScan Analysis Software</title>
  <meta name="Author" content="Dan Zollars, University of Texas Health Science Center" />
  <meta name="keywords" content="ultrascan analytical ultracentrifugation lims AUC bead modelling SAXS SANS Borries Demeler ultrascan3 van Holde Weischet 2DSA Genetic Algorithm 2-dimensional spectrum analysis" />
  <meta name="description" content="Website for the UltraScan data analysis software" />
  <meta name="robots" content="index, follow" />
  <meta name="verify-v1" content="+TIfXSnY08mlIGLtDJVkQxTV4kDYMoWu2GLfWLI7VBE=" />
  <link rel="shortcut icon" href="images/favicon.ico" />
  <link href="$utilities_css" rel="stylesheet" type="text/css" />
  <link href="$common_css" rel="stylesheet" type="text/css" />
  <script src="$main_js" type="text/javascript"></script>
  <link rel='stylesheet' type='text/css' href='$index_css' />

HTML;

if ( ! empty( $js ) )
{
  foreach ( explode( ',', $js ) as $script )
  {
    $script = htmlspecialchars( asset_url( trim( $script ), $common_dir ), ENT_QUOTES, 'UTF-8' );
    echo "  <script src=\"$script\" type=\"text/javascript\"></script>\n";
  }
}

echo<<<HTML

</head>

<body >
<!-- begin header -->
<div id="header" class="text-left">
   <table class='noborder'>
   <tr><td><img src='images/USLIMS3-banner.png' alt='USLims 3 banner' /></td>
       <td class='w-400px-valign-middle'></td>
   </tr>
   </table>

HTML;

  include $common_dir . 'topmenu.php';

echo<<<HTML
 
</div>
<!-- Begin page content -->
<div id='page'>

HTML;

include 'links.php';
