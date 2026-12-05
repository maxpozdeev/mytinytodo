<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

if (null === MTTVars::$settingsPageFile) {
    throw new Exception("Unexpected usage");
}

final class UserAccountSettings {
    private static User $user;
    static function load()
    {
        $userRepo = new UserRepo(DBConnection::instance());
        $user = $userRepo->findUserById(userId());
        if (!$user) {
            die("User not found");
        }
        static::$user = $user;
    }
    static function get(string $key): string
    {
        if ($key === 'pwhash' || $key === 'extra')
            return '';

        return (string) (static::$user->{$key} ?? '');
    }

    static function getExtra(): ?array
    {
        return static::$user->extra;
    }

    static function getAppPasswords(): ?array
    {
        $extra = static::getExtra() ?? [];
        if (!isset($extra['apppasswords']) || !is_array($extra['apppasswords'])) {
            return null;
        }
        return $extra['apppasswords'];
    }

    static function sendError(string $error) {
        ErrorApiResponse::sendWithMessage($error, 200);
    }

    static function sendOk(bool $saved = true, ?string $message = null, ?array $additional = null) {
        $data = [
            'ok' => true,
            'saved' => $saved ? 1 : 0,
        ];
        if (!is_null($message)) {
            $data['msg'] = $message;
        }
        if ($additional) {
            foreach ($additional as $k => $v) {
                $data[$k] = $v;
            }
        }
        (new JsonApiResponse($data))->send();
    }

    static function editName(string $name)
    {
        $errPrefix = __("cantChange", false, __("name"));
        if ($name === static::$user->name) {
            static::sendOk(false, __("nothingToChange"));
            return;
        }
        if (!static::$user->setName($name, $error)) {
            static::sendError($errPrefix. " ". $error);
            return;
        }
        $userRepo = new UserRepo(DBConnection::instance());
        $userRepo->updateUserProperties(static::$user);
        MTTVars::$user = static::$user->name;
        static::sendOk();
        return;
    }

    static function editUsername(string $username)
    {
        $errPrefix = __("cantChange", false, __("username"));
        if ($username === static::$user->username) {
            static::sendOk(false, __("nothingToChange"));
            return;
        }
        if (!static::$user->setUsername($username, $error)) {
            static::sendError($errPrefix. " ". $error);
            return;
        }
        $userRepo = new UserRepo(DBConnection::instance());
        if (!$userRepo->canSaveUser(static::$user, $error)) {
            static::sendError($errPrefix. " ". $error);
            return;
        }
        $userRepo->updateUserProperties(static::$user);
        MTTVars::$username = static::$user->username;
        static::sendOk();
        return;
    }

    static function editEmail(string $email)
    {
        $errPrefix = __("cantChange", false, __("email"));
        if ($email === static::$user->email) {
            static::sendOk(false, __("nothingToChange"));
            return;
        }
        if (!static::$user->setEmail($email, $error)) {
            static::sendError($errPrefix. " ". $error);
            return;
        }
        $userRepo = new UserRepo(DBConnection::instance());
        if (!$userRepo->canSaveUser(static::$user, $error)) {
            static::sendError($errPrefix. " ". $error);
            return;
        }
        $userRepo->updateUserProperties(static::$user);
        static::sendOk();
        return;
    }

    static function editPassword(
        #[SensitiveParameter]
        string $password,
        #[SensitiveParameter]
        string $newpassword,
        #[SensitiveParameter]
        string $newpassword2)
    {
        $errPrefix = __("cantChange", false, __("password"));
        if ($newpassword !== $newpassword2) {
            static::sendError($errPrefix. " ". __("wrongConfirmPassword"));
            return;
        }
        if ($newpassword === '') {
            static::sendError($errPrefix. " ". __("emptyValue"));
            return;
        }
        if (!isPasswordEqualsToHash($password, static::$user->pwhash)) {
            static::sendError($errPrefix. " ". __("invalidPassword"));
            return;
        }
        static::$user->setPassword($newpassword);
        $userRepo = new UserRepo(DBConnection::instance());
        $userRepo->updateUserProperties(static::$user);
        MTTVars::$userPwToken = static::$user->pwtoken;
        $_SESSION['sign'] = sessionSignature(static::$user->pwtoken); # to keep session logged
        static::sendOk();
        return;
    }

    static function createAppPassword(string $name)
    {
        if ($name === '') {
            $name = "New password";
        }

        $extra = static::getExtra() ?? [];
        $newPass = randomString2(24);
        $newHash = passwordHash($newPass);

        $passwords = static::getAppPasswords() ?? [];
        $passwords[] = [
            "hash" => $newHash,
            "name" => $name,
            "created" => time(),
            "uuid" => generateUUID(),
        ];
        $extra['apppasswords'] = $passwords;
        $json = json_encode($extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $db = DBConnection::instance();
        $db->ex("UPDATE {$db->prefix}users SET extra=? WHERE id=?", [$json, userId()]);

        $msg = __('apppassword_created', true);
        $msg = sprintf($msg, "<b>". htmlspecialchars($newPass). "</b>");
        static::sendOk(true, $msg, ['isHtmlMsg'=>true]);
        return;
    }

    static function revokeAppPassword(string $uuid)
    {
        $errPrefix = __("cantChange", false, __("appPassword"));
        if ($uuid === '') {
            static::sendError($errPrefix. " ". __("emptyValue"));
            return;
        }
        $extra = static::getExtra() ?? [];
        $passwords = static::getAppPasswords() ?? [];
        $count = count($passwords);
        $passwords = array_filter($passwords, function ($row) use ($uuid) {
            if (isset($row['uuid']) && $row['uuid'] === $uuid) {
                return false;
            }
            return true;
        });
        if (count($passwords) === $count) {
            static::sendError($errPrefix. " ". __("nothingToChange"));
            return;
        }
        $extra['apppasswords'] = $passwords;
        $json = json_encode($extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $db = DBConnection::instance();
        $db->ex("UPDATE {$db->prefix}users SET extra=? WHERE id=?", [$json, userId()]);
        static::sendOk();
        return;
    }
}

UserAccountSettings::load();

function _c(string $key)
{
    echo htmlspecialchars(UserAccountSettings::get($key));
}


if (isset($_POST['edit_name'])) {
    UserAccountSettings::editName( _post('name') );
}
else if (isset($_POST['edit_username'])) {
    UserAccountSettings::editUsername( _post('username') );
}
else if (isset($_POST['edit_email'])) {
    UserAccountSettings::editEmail( _post('email') );
}
else if (isset($_POST['edit_password'])) {
    UserAccountSettings::editPassword(_post('password'), _post('newpassword'), _post('newpassword2'));
}
else if (isset($_POST['new_ap'])) {
    UserAccountSettings::createAppPassword(_post('ap_name'));
}
else if (isset($_POST['revoke_ap'])) {
    UserAccountSettings::revokeAppPassword(_post('revoke_ap'));
}
else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    jsonSend([
        'ok' => false
    ]);
    return;
}


function printAppPasswordsTable()
{
    $passwords = UserAccountSettings::getAppPasswords() ?? [];
    if (!$passwords) {
        return;
    }
    $formatter = MTTDateTimeFormatter::fromGlobals();
    print "<table style='margin-top:1rem;'><tr><th style='min-width:150px;'>".__('th_name', true).
        "</th><th>".__('th_created', true)."</th><th></th></tr>";

    foreach ($passwords as $row) {
        $name = htmlspecialchars($row['name']);
        $created = htmlspecialchars($formatter->timestampToDatetime( (int)($row['created'] ?? 0) ));
        $uuid = htmlspecialchars($row['uuid'] ?? '');
        print "<tr><td>$name</td><td>$created</td><td>".
            '<form action="'. mtt_get_settings_page_url(). '" method="post" data-ok-reload="yes">'.
            '<input type="hidden" name="revoke_ap" value="'. $uuid. '">'.
            "<button>". __('btn_revoke', true). "</button></form></td></tr>";
    }

    print "</table>";
}

?>

<h2> <?php _e('set_account');?> </h2>

<div class="mtt-settings-table">

<div class="tr">
  <div class="th"><?php _e('name');?></div>
  <div class="td">
    <form action="<?php mtt_settings_page_url(); ?>" method="post" data-ok-reload="yes">
    <input type="hidden" name="edit_name" value="1">
    <input name="name" value="<?php _c('name'); ?>" class="in350"> <br>
    <div class="form-row-buttons"><button type="submit"><?php _e('set_save'); ?></button></div>
    </form>
  </div>
</div>

<div class="tr">
  <div class="th"><?php _e('username');?></div>
  <div class="td">
    <form action="<?php mtt_settings_page_url(); ?>" method="post" data-ok-reload="yes">
    <input type="hidden" name="edit_username" value="1">
    <input name="username" value="<?php _c('username'); ?>" class="in350"> <br>
    <div class="form-row-buttons"><button type="submit"><?php _e('set_save'); ?></button></div>
    </form>
  </div>
</div>

<div class="tr">
  <div class="th"><?php _e('email');?></div>
  <div class="td">
    <form action="<?php mtt_settings_page_url(); ?>" method="post" data-ok-reload="yes">
    <input type="hidden" name="edit_email" value="1">
    <input type="email" name="email" value="<?php _c('email'); ?>" class="in350">
    <div class="form-row-buttons"><button type="submit"><?php _e('set_save'); ?></button></div>
    </form>
  </div>
</div>

<div class="tr">
  <div class="th"><?php _e('password');?></div>
  <div class="td">
    <form action="<?php mtt_settings_page_url(); ?>" method="post" data-ok-reload="yes">
    <input type="hidden" name="edit_password" value="1">
    <?php _e('password'); ?> <br>
    <input type="password" name="password" value="" class="in350" autocomplete="current-password"> <br>
    <?php _e('new_password'); ?> <br>
    <input type="password" name="newpassword" value="" class="in350" autocomplete="new-password"> <br>
    <?php _e('confirm_new_password'); ?> <br>
    <input type="password" name="newpassword2" value="" class="in350" autocomplete="new-password">
    <div class="form-row-buttons"><button type="submit"><?php _e('set_save'); ?></button></div>
     </form>
  </div>
</div>

<div class="tr">
  <div class="th"><?php _e('set_apppasswords_h');?></div>
  <div class="td">
    <form action="<?php mtt_settings_page_url(); ?>" method="post" data-ok-reload="yes">
    <input type="hidden" name="new_ap" value="1">
    <input type="text" name="ap_name" value="" class="in350" placeholder="<?php _e('set_apppassword_placeholder'); ?>">
    <div class="form-row-buttons"><button type="submit"><?php _e('btn_add'); ?></button></div>
    </form>
    <?php printAppPasswordsTable(); ?>
  </div>
</div>

</div>
</form>
