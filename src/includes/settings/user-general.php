<?php

if (null === MTTVars::$settingsPageFile) {
    throw new Exception("Unexpected usage");
}

function _c(string $key)
{
    if (defined('MTT_DEMO') && $key === 'lang' && MTTVars::$forcedLang !== null) {
        return MTTVars::$forcedLang;
    }
    return Config::get($key);
}

$formatter = MTTDateTimeFormatter::fromGlobals();

if (isset($_POST['save']))
{
    $langs = getLangs();
    Config::$userSchema['lang']['options'] = array_keys($langs);
    $t = [ 'ok' => true, 'saved' => 1 ];
    $j = UserConfig::requestDomain(Config::userDomain) ?? [];
    $config = ConfigDictionary::dictionary($j, Config::$userSchema) ;

    $config->set('lang', _post('lang'));

    // in Demo mode we can set only language by cookies
    if (defined('MTT_DEMO')) {
        setcookie('lang', $config->get('lang'), 0, url_dir(get_unsafe_mttinfo('url')));
        jsonSend($t);
        return;
    }
    if (isset($_COOKIE['lang'])) {
        // remove lang cookie
        setcookie('lang', '', 1, url_dir(get_unsafe_mttinfo('url')));
    }

    // Do not set invalid timezone
    try {
        $tz = trim(_post('timezone'));
        $testTZ = new DateTimeZone($tz); //will throw Exception on invalid timezone
        $config->set('timezone', $tz);
    }
    catch (Exception $e) {
    }
    $config->set('firstdayofweek', (int)_post('firstdayofweek'));
    $config->set('dateformat', removeNewLines(_post('dateformat')) );
    $config->set('dateformat2', removeNewLines(_post('dateformat2')) );
    $config->set('dateformatshort', removeNewLines(_post('dateformatshort')) );
    $config->set('clock', (int)_post('clock'));
    $config->set('showdate', (int)_post('showdate'));
    $config->set('showdateInline', (int)_post('showdateInline'));
    $config->set('showtime', (int)_post('showtime'));
    $config->set('exactduedate', (int)_post('exactduedate'));
    $config->set('appearance', removeNewLines(trim(_post('appearance'))) );
    $config->set('autotag', (int)_post('autotag'));
    $config->set('newTaskCounter', (int)_post('newTaskCounter'));
    $config->set('newTaskCounterIcon', (int)_post('newTaskCounterIcon'));

    UserConfig::saveDomain(Config::userDomain, $config->asArray());
    jsonSend($t);
    return;
}

?>

<h2> <?php _e('set_general');?> </h2>

<form action="<?php mtt_settings_page_url(); ?>" method="post" data-ok-reload="yes">
<div class="mtt-settings-table">

<div class="tr">
  <div class="th"><?php _e('set_language');?></div>
  <div class="td"> <select name="lang"><?php echo selectOptionsA(getLangs(), _c('lang')); ?></select> </div>
</div>

<div class="tr">
<div class="th"><?php _e('set_timezone');?></div>
<div class="td">
 <select name="timezone"><?php echo selectOptions(timezoneIdentifiers(), _c('timezone')); ?></select>
</div></div>

<div class="tr">
<div class="th"><?php _e('set_firstdayofweek');?></div>
<div class="td">
 <select name="firstdayofweek"><?php echo selectOptions(__('days_long'), _c('firstdayofweek')); ?></select>
</div></div>

<div class="tr">
<div class="th"><?php _e('set_date');?></div>
<div class="td">
 <input name="dateformat" size="8" value="<?php echo htmlspecialchars(_c('dateformat'));?>" />
 <select onchange="if(this.value!=0) this.form.dateformat.value=this.value;">
 <?php $ts = strtotime('2023-09-05 09:15:25');
 echo selectOptions(array(
    'F j, Y' => $formatter->formatTime('F j, Y', $ts),
    'M j, Y' => $formatter->formatTime('M j, Y', $ts),
    'j M Y'  => $formatter->formatTime('j M Y', $ts),
    'j F Y'  => $formatter->formatTime('j F Y', $ts),
    'n/j/Y'  => $formatter->formatTime('n/j/Y', $ts),
    'd.m.Y'  => $formatter->formatTime('d.m.Y', $ts),
    'j. F Y' => $formatter->formatTime('j. F Y', $ts),
    0 => __('set_custom')), _c('dateformat'), 0); ?>
 </select>
</div></div>

<div class="tr">
<div class="th"><?php _e('set_date2');?></div>
<div class="td">
 <input name="dateformat2" size="8" value="<?php echo htmlspecialchars(_c('dateformat2'));?>" />
 <select onchange="if(this.value!=0) this.form.dateformat2.value=this.value;">
 <?php echo selectOptions(array(
       'Y-m-d' => 'yyyy-mm-dd ('. date('Y-m-d', $ts). ')',
       'n/j/y' => 'm/d/yy ('. date('n/j/y', $ts). ')',
       'd.m.y' => 'dd.mm.yy ('. date('d.m.y', $ts). ')',
       'd/m/y' => 'dd/mm/yy ('. date('d/m/y', $ts). ')',
       0 => __('set_custom')), _c('dateformat2'), 0);  ?>
 </select>
</div></div>

<div class="tr">
<div class="th"><?php _e('set_shortdate');?></div>
<div class="td">
 <input name="dateformatshort" size="8" value="<?php echo htmlspecialchars(_c('dateformatshort'));?>" />
 <select onchange="if(this.value!=0) this.form.dateformatshort.value=this.value;">
 <?php echo selectOptions(array(
    'M d' => $formatter->formatTime('M d', $ts),
    'j M' => $formatter->formatTime('j M', $ts),
    'n/j' => $formatter->formatTime('n/j', $ts),
    'd.m' => $formatter->formatTime('d.m', $ts),
    0 => __('set_custom')), _c('dateformatshort'), 0); ?>
 </select>
</div></div>

<div class="tr">
<div class="th"><?php _e('set_clock');?></div>
<div class="td">
 <select name="clock"><?php echo selectOptions(array(
    12 => __('set_12hour'). ' ('. date('g:i A', $ts). ')',
    24 => __('set_24hour'). ' ('. date('H:i', $ts). ')'), _c('clock')); ?>
 </select>
</div></div>

<div class="tr">
<div class="th"><?php _e('set_showdate');?></div>
<div class="td">
 <label><input type="radio" name="showdate" value="1" <?php if(_c('showdate')) echo 'checked="checked"'; ?> /> <?php _e('set_enabled');?></label> <br>
 <label><input type="radio" name="showdate" value="0" <?php if(!_c('showdate')) echo 'checked="checked"'; ?> /> <?php _e('set_disabled');?></label> <br>
 <label><input type="checkbox" name="showdateInline" value="1" <?php if(_c('showdateInline')) echo 'checked="checked"'; ?> /> <?php _e('set_showdate_inline');?></label> <br>
 <label><input type="checkbox" name="showtime" value="1" <?php if(_c('showtime')) echo 'checked="checked"'; ?> /> <?php _e('set_showtime');?></label>
</div>
</div>

<div class="tr">
<div class="th"><?php _e('set_exactduedate');?></div>
<div class="td">
 <label><input type="radio" name="exactduedate" value="1" <?php if(_c('exactduedate')) echo 'checked="checked"'; ?> /> <?php _e('set_enabled');?></label> <br/>
 <label><input type="radio" name="exactduedate" value="0" <?php if(!_c('exactduedate')) echo 'checked="checked"'; ?> /> <?php _e('set_disabled');?></label>
</div></div>

<div class="tr">
<div class="th"><?php _e('set_appearance');?></div>
<div class="td">
 <label><input type="radio" name="appearance" value="system" <?php if(_c('appearance') == 'system') echo 'checked="checked"'; ?> /> <?php _e('set_appearance_system');?></label> <br>
 <label><input type="radio" name="appearance" value="light"  <?php if(_c('appearance') == 'light')  echo 'checked="checked"'; ?> /> <?php _e('set_appearance_light');?></label> <br>
 <label><input type="radio" name="appearance" value="dark"  <?php if(_c('appearance') == 'dark')  echo 'checked="checked"'; ?> /> <?php _e('set_appearance_dark');?></label>
</div>
</div>

<div class="tr">
<div class="th"><?php _e('set_autotag');?> <div class="descr"><?php _e('set_autotag_descr');?></div></div>
<div class="td">
 <label><input type="radio" name="autotag" value="1" <?php if(_c('autotag')) echo 'checked="checked"'; ?> /> <?php _e('set_enabled');?></label> <br/>
 <label><input type="radio" name="autotag" value="0" <?php if(!_c('autotag')) echo 'checked="checked"'; ?> /> <?php _e('set_disabled');?></label>
</div></div>

<div class="tr">
  <div class="th"><?php _e('set_newtaskcounter_h');?></div>
  <div class="td">
    <label><input type="checkbox" name="newTaskCounter" value="1" <?php if(_c('newTaskCounter')) echo 'checked="checked"'; ?> /> <?php _e('set_newtaskcounter');?></label> <br>
    <label><input type="checkbox" name="newTaskCounterIcon" value="1" <?php if(_c('newTaskCounterIcon')) echo 'checked="checked"'; ?> /> <?php _e('set_newtaskcountericon');?></label>
  </div>
</div>

<div class="tr form-bottom-buttons">
  <button type="submit"><?php _e('set_submit'); ?></button>
</div>

</div>
</form>
