<?php
require_once '../Config/database.php';

logout_user();

header('Location: index.php');
exit;


?>