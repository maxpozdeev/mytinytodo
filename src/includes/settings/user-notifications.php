<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

if (null === MTTVars::$settingsPageFile) {
    throw new Exception("Unexpected usage");
}

function _notifications_config(): ConfigDictionary
{
    $j = UserConfig::requestDomain(Config::userDomain) ?? [];
    return ConfigDictionary::dictionary($j, Config::$userSchema);
}

$isMultiuser = (bool) MTT_MULTIUSER;

if (isset($_POST['save']))
{
    $config = _notifications_config();
    $config->set('emailNotifyNewTaskByMe', (int)_post('emailNotifyNewTaskByMe'));
    $config->set('emailNotifyNewTaskByOthers', (int)_post('emailNotifyNewTaskByOthers'));
    UserConfig::saveDomain(Config::userDomain, $config->asArray());
    jsonSend(['ok' => true, 'saved' => 1]);
    return;
}

$config = _notifications_config();
$othersDisabled = !$isMultiuser;

$userEmail = '';
$userRepo = new UserRepo(DBConnection::instance());
$user = $userRepo->findUserById((int)userId());
if ($user) {
    $userEmail = (string)$user->email;
}

?>
<h2> <?php _e('set_notifications');?> </h2>

<form action="<?php mtt_settings_page_url(); ?>" method="post" data-ok-reload="yes">
<div class="mtt-settings-table">

<div class="tr">
  <div class="th">
    <?php _e('set_email_notify');?>
    <div class="descr"><?php _e('set_email_notify_descr'); ?></div>
  </div>
  <div class="td">
    <label>
        <input type="checkbox" name="emailNotifyNewTaskByMe" value="1" <?php if ((int)$config->get('emailNotifyNewTaskByMe')) echo 'checked="checked"'; ?> />
        <?php _e('set_email_notify_by_me');?>
    </label> <br>
    <label>
        <input type="checkbox" name="emailNotifyNewTaskByOthers" value="1" <?php if ($othersDisabled) echo 'disabled="disabled"'; ?>
            <?php if ((int)$config->get('emailNotifyNewTaskByOthers')) echo 'checked="checked"'; ?> />
        <?php _e('set_email_notify_by_others');?>
    </label>
<?php if ($userEmail === ''): ?>
    <div><br><i><?php _e('set_email_notify_no_email');?></i></div>
<?php endif; ?>
  </div>
</div>

<div class="tr form-bottom-buttons">
  <button type="submit"><?php _e('set_submit'); ?></button>
</div>

</div>
</form>
