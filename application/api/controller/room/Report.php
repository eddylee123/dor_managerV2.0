<?php


namespace app\api\controller\room;


use app\api\controller\BaseController;
use app\api\service\user\ReportService;
use app\api\validate\LightValidate;

class Report extends BaseController
{
    public function __construct()
    {
        parent::_initialize();
    }

    public function daily()
    {
        $rs = ReportService::instance()->daily($this->OrgId);

        app_response(200, $rs);
    }

    public function exportDaily()
    {
        $rs = ReportService::instance()->exportDaily($this->OrgId);

        app_response(200, $rs);
    }

    public function lightList()
    {
        $rs = ReportService::instance()->lightList($this->OrgId, $this->Data['MONTH']);

        app_response(200, $rs);
    }

    public function lightSave()
    {
        $validate = new LightValidate();
        if (!empty($this->Data['DATA'])) {
            foreach ($this->Data['DATA'] as $item) {
                $result = $validate->scene('add')->check($item);
                if (!$result) {
                    app_exception($validate->getError());
                }
            }
        }

        $rs = ReportService::instance()->lightSave($this->OrgId,
            $this->Data['MONTH'],
            $this->Data['DATA'],
            $this->Data['EXPLAIN']);

        app_response(200, $rs);
    }

}