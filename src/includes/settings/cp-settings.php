<?php

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2009-2011,2020-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

if (null === MTTVars::$settingsPageFile) {
    throw new Exception("Unexpected usage");
}

?>

<div id="page_settings">

<h1 class="page-title"><?php _e('a_controlpanel');?></h1>

<div id="settings_msg" style="display:none"></div>

<div id="settings_container">

<div id="settings_menu">
  <p><a href="<?php mtturl('controlpanel/general'); ?>"><?php _e('set_general');?></a></p>
  <p><a href="<?php mtturl('controlpanel/users'); ?>"><?php _e('set_users');?></a></p>
  <p><a href="<?php mtturl('controlpanel/css'); ?>"><?php _e('set_customcss');?></a></p>
  <p><a href="<?php mtturl('controlpanel/backup'); ?>"><?php _e('set_backup');?></a></p>
  <p><a href="<?php mtturl('controlpanel/updater'); ?>"><?php _e('set_updater');?></a></p>
  <p><a href="<?php mtturl('controlpanel/extensions'); ?>"><?php _e('set_extensions');?></a></p>
</div>

  <div id="settings_content">
<?php
    if (null !== MTTVars::$settingsPageFile && file_exists(MTTVars::$settingsPageFile)) {
        require_once(MTTVars::$settingsPageFile);
    }
    else {
        echo "Page not found";
    }
?>
  </div>

</div>

</div>
