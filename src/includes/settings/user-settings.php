<?php

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

if (null === MTTVars::$settingsPageFile) {
    throw new Exception("Unexpected usage");
}

?>

<div id="page_settings">

<h1 class="page-title"><?php _e('a_settings');?></h1>

<div id="settings_container">

  <div id="settings_menu">
    <p><a href="<?php mtturl('settings/general'); ?>"><?php _e('set_general');?></a></p>
    <p><a href="<?php mtturl('settings/account'); ?>"><?php _e('set_account');?></a></p>
    <p><a href="<?php mtturl('settings/notifications'); ?>"><?php _e('set_notifications');?></a></p>
  </div>

  <div id="settings_content">
<?php
    if (null !== MTTVars::$settingsPageFile) {
        require_once(MTTVars::$settingsPageFile);
    }
    else {
        echo "Content not found";
    }
?>
  </div>

</div>

</div>
