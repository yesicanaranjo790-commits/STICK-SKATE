<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();
session_destroy();

header("Location: login.html");
exit();
?>
