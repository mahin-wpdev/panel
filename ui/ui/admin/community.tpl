{include file="sections/header.tpl"}

<center><a href="https://s.id/standwithpalestine" target="_blank"><img
            src="https://raw.githubusercontent.com/Safouene1/support-palestine-banner/master/banner-support.svg"
            class="img-responsive"></a></center>
<br><br>

<div class="row">
    <div class="col-sm-6">

        <div class="box box-hovered mb20 box-primary">
            <div class="box-header">
                <h3 class="box-title">{Lang::T('Contribution')} PHPNuxBill</h3>
            </div>
            <div class="box-body">
                <a href="https://github.com/mahin-wpdev/panel/graphs/contributors" target="_blank">
                    <img src="https://contrib.rocks/image?repo=mahin-wpdev/panel&columns=10" width="100%" />
                </a>
            </div>
        </div>
    </div>
    <div class="col-sm-6">
        <div class="box box-hovered mb20 box-primary">
            <div class="box-header">
                <h3 class="box-title">{Lang::T('JM Broadband Panel Support')}</h3>
            </div>
            <div class="box-body">{Lang::T('Open a GitHub issue for bug reports, questions and support.')}</div>
            <div class="box-footer">
                <div class="btn-group btn-group-justified" role="group" aria-label="...">
                    <a href="https://github.com/mahin-wpdev/panel/issues" target="_blank"
                        class="btn btn-primary btn-sm btn-block"><i class="ion ion-chatboxes"></i> {Lang::T('GitHub Issues')}</a>
                    <a href="https://github.com/mahin-wpdev/panel" target="_blank" class="btn btn-primary btn-sm btn-block"><i
                            class="ion ion-chatboxes"></i> {Lang::T('Project Repository')}</a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-sm-6">
        <div class="box box-primary box-hovered mb20">
            <div class="box-header"><h3 class="box-title">JM Broadband Panel</h3></div>
            <div class="box-body">For project support, bug reports and technical questions, use the official repository.</div>
            <div class="box-footer"><a href="https://github.com/mahin-wpdev/panel/issues" target="_blank" class="btn btn-primary btn-sm btn-block">GitHub Issues</a></div>
        </div>
    </div>
    <div class="col-sm-6" id="update">
        <div class="box box-primary box-hovered mb20 activities">
            <div class="box-header">
                <h3 class="box-title">JM BROADBAND PANEL</h3>
            </div>
            <div class="box-body">
                <b>PHPNuxBill</b>
                {Lang::T('JM Broadband billing and network management panel, based on PHPNuxBill.')}<br>{Lang::T('Watch project –')} <a
                    href="https://github.com/mahin-wpdev/panel" target="_blank">{Lang::T('IN HERE')}</a>
            </div>
            <div class="box-footer" id="currentVersion">ver</div>
            <div class="box-footer" id="latestVersion">ver</div>
            <div class="box-footer">
                <div class="btn-group btn-group-justified" role="group" aria-label="...">
                    <form method="post" action="./update.php" style="display:inline">
                        <input type="hidden" name="csrf_token" value="{$csrf_token|escape:'html'}">
                        <button type="submit" class="btn btn-success btn-sm btn-block">{Lang::T('Install Latest Version')}</button>
                    </form>
                    <a href="https://github.com/mahin-wpdev/panel/archive/refs/heads/master.zip" target="_blank"
                        class="btn btn-warning btn-sm btn-block text-black">{Lang::T('Download Latest Version')}</a>
                </div>
                <center><a href="{Text::url('community/rollback')}"
                        class="btn btn-link btn-sm btn-block">{Lang::T('Select Old Version')}</a>
                </center>
            </div>
            <div class="box-footer">
                <div class="btn-group btn-group-justified" role="group" aria-label="...">
                    <a href="./CHANGELOG.md" target="_blank"
                        class="btn btn-default btn-sm btn-block">{Lang::T('Current Changelog')}</a>
                    <a href="https://github.com/mahin-wpdev/panel/blob/master/CHANGELOG.md" target="_blank"
                        class="btn btn-default btn-sm btn-block">{Lang::T('Repo Changelog')}</a>
                </div>
            </div>
            <div class="box-footer">
                {Lang::T('If you download the update file manually, sometimes the update may change the database structure. After the file is successfully uploaded, click this button to update the database structure.')}
                <form method="post" action="./update.php">
                    <input type="hidden" name="csrf_token" value="{$csrf_token|escape:'html'}">
                    <input type="hidden" name="step" value="4">
                    <button type="submit" class="btn btn-default btn-sm btn-block">{Lang::T('Update Database')}</button>
                </form>
            </div>
        </div>

        <div class="box box-hovered mb20 box-primary">
    <div class="box-header">
        <h3 class="box-title">{Lang::T('Credits')}</h3>
    </div>
    <div class="box-body">
        <div class="table-responsive">
            <table class="table table-bordered table-striped table-hover">
                <thead>
                    <tr>
                        <th>{Lang::T('Souce')}</th>
                        <th>{Lang::T('Details')}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Bootstrap V3</td>
                        <td>
                            <a href="https://getbootstrap.com/docs/3.4/" target="_blank">
                                <i class="glyphicon glyphicon-globe"></i> {Lang::T('Visit')}
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td>Admin LTE V3</td>
                        <td>
                            <a href="https://adminlte.io/themes/v3/" target="_blank">
                                <i class="glyphicon glyphicon-globe"></i> {Lang::T('Visit')}
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td>Smarty Template V4</td>
                        <td>
                            <a href="https://www.smarty.net/" target="_blank">
                                <i class="glyphicon glyphicon-globe"></i> {Lang::T('Visit')}
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td>PHP IdiORM</td>
                        <td>
                            <a href="https://idiorm.readthedocs.io/" target="_blank">
                                <i class="glyphicon glyphicon-globe"></i> {Lang::T('Visit')}
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td>PHP mPDF</td>
                        <td>
                            <a href="https://mpdf.github.io/" target="_blank">
                                <i class="glyphicon glyphicon-globe"></i> {Lang::T('Visit')}
                            </a>
                        </td>
                    </tr>
                   <tr>
                        <td>PHP QRCode</td>
                        <td>
                            <a href="http://phpqrcode.sourceforge.net/" target="_blank">
                                <i class="glyphicon glyphicon-globe"></i> {Lang::T('Visit')}
                            </a>
                        </td>
                    </tr>
                   <tr>
                        <td>PHP Net_RouterOS</td>
                        <td>
                            <a href="https://github.com/pear2/Net_RouterOS" target="_blank">
                                <i class="glyphicon glyphicon-globe"></i> {Lang::T('Visit')}
                            </a>
                        </td>
                    </tr>
                   <tr>
                        <td>Summernote</td>
                        <td>
                            <a href="https://summernote.org/" target="_blank">
                                <i class="glyphicon glyphicon-globe"></i> {Lang::T('Visit')}
                            </a>
                        </td>
                    </tr>
                  <tr>
                        <td>PHP Mailer</td>
                        <td>
                            <a href="https://github.com/PHPMailer/PHPMailer/" target="_blank">
                                <i class="glyphicon glyphicon-globe"></i> {Lang::T('Visit')}
                            </a>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>
<script>
    window.addEventListener('DOMContentLoaded', function() {
        $.getJSON("./version.json?" + Math.random(), function(data) {
            $('#currentVersion').html('Current Version: ' + data.version);
        });
        $.getJSON("https://raw.githubusercontent.com/mahin-wpdev/panel/master/version.json?" + Math
            .random(),
            function(data) {
                $('#latestVersion').html('Latest Version: ' + data.version);
            });
    });
</script>
{include file="sections/footer.tpl"}
