<?php

// The page we wish to display
$page = $_GET[ 'page' ];
$file = basename($page) . '.php';

exec($page);

?>
