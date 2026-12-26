<?php
echo 'php.ini: ' . php_ini_loaded_file() . '<br>';
echo 'sodium: ' . (extension_loaded('sodium') ? 'ON' : 'OFF');