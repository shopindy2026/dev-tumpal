<?php
$html = file_get_contents("https://app.shopindy.id/merchant/login");
preg_match_all('/--primary:\s*(.*?);/', $html, $matches);
print_r($matches);
preg_match_all('/class="[^"]*bg-[^"]*"/', $html, $classes);
print_r(array_unique($classes[0]));
