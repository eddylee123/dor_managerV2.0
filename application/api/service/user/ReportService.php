<?php


namespace app\api\service\user;


use app\api\model\config\Config;
use app\api\model\place\Light;
use app\api\model\place\LightExp;
use app\api\model\place\Place;
use app\api\model\place\PlaceRepair;
use app\api\model\record\CheckinRecord;
use app\api\model\record\Visitor;
use app\api\service\api\CommonService;
use app\api\service\BaseService;
use think\Db;
use think\Exception;
use function fast\e;

class ReportService extends BaseService
{
    protected $repairModel;
    protected $placeModel;
    protected $configModel;
    protected $lightModel;
    protected $lightExpModel;
    protected $checkinModel;

    public function __construct()
    {
        $this->repairModel = new PlaceRepair();
        $this->placeModel = new Place();
        $this->configModel = new Config();
        $this->lightModel = new Light();
        $this->lightExpModel = new LightExp();
        $this->checkinModel = new CheckinRecord();
    }

    public function daily(string $orgId)
    {
        //厂内
        $list = $this->getCnt($orgId, ['A','B','C']);
        $data = [];
        if (!empty($list)) {
//            $emptySql = "SELECT
//            LINK_TYPE,
//            SUM(CASE WHEN SEX = 1 AND STATUS = 'EMPTY'  then 1 else 0 end) 男空房间,
//            SUM(CASE WHEN SEX = 0 AND STATUS = 'EMPTY'  then 1 else 0 end) 女空房间
//            FROM (
//            SELECT p.ID,p.LINK_TYPE,p.`STATUS`,SUBSTRING(SUBSTRING_INDEX(FIELD_VALUE,':',-1),1,1) SEX
//            FROM dor_place p
//            LEFT JOIN dor_place_prop pp ON p.NO = pp.FIELD_NAME
//            WHERE pp.FIELD_VALUE IS NOT NULL
//            AND p.TYPE='ROOM' AND p.ORG_ID='{$orgId}' AND DELETE_TIME IS NULL) a
//            GROUP BY LINK_TYPE";
//
//            $emptyArr = Db::query($emptySql);
//            $emptyArr = array_group_by($emptyArr, 'LINK_TYPE');

            //外租宿舍
            $listOut = $this->getCnt($orgId, ['D','E']);
            $listOut = array_map(function ($it) {
                $it['LINK_TYPE'] = 100;
                return $it;
            }, $listOut);

            $list = array_merge($list, $listOut);

            $emptyArr = $this->placeModel
                ->where('TYPE','ROOM')
                ->where('STATUS','EMPTY')
                ->where('ORG_ID',$orgId)
                ->group('LINK_TYPE')
                ->column('COUNT(*) 空房间数', 'LINK_TYPE');

            $roomT = $this->configModel->getConf('06', 'ROOM_TYPE');
            foreach ($list as $key => $val) {
//                $empty = $emptyArr[$val['LINK_TYPE']] ?? 0;
//                $empty = reset($empty);
//                $manN = $empty['男空房间'] ?? 0;
//                $womanN = $empty['女空房间'] ?? 0;
                $val['空房间数'] = $emptyArr[$val['LINK_TYPE']] ?? 0;
                if ($val['LINK_TYPE'] == 100) {
                    $val['房间类型'] = '外租宿舍员工床位数';
                }elseif ($val['LINK_TYPE'] == 99) {
                    $val['房间类型'] = '招待房/外来人员床位数';
                } else {
                    $val['房间类型'] = $roomT[$val['LINK_TYPE']] ?? '';
                }

                unset($val['LINK_TYPE']);
                $data[] = $val;
            }


            //统计求和
            $data[] = [
                '男员工已住' => array_sum(array_column($data, '男员工已住')),
                '男员工未住' => array_sum(array_column($data, '男员工未住')),
                '女员工已住' => array_sum(array_column($data, '女员工已住')),
                '女员工未住' => array_sum(array_column($data, '女员工未住')),
                '男员工杂物' => array_sum(array_column($data, '男员工杂物')),
                '女员工杂物' => array_sum(array_column($data, '女员工杂物')),
                '床位总数' => array_sum(array_column($data, '床位总数')),
                '房间总数' => array_sum(array_column($data, '房间总数')),
                '空房间数' => array_sum(array_column($data, '空房间数')),
                '房间类型' => '合计床位数'
            ];
        }

        return compact('data');
    }

    public function exportDaily(string $orgId)
    {
        $data = $this->daily($orgId);

        return CommonService::instance()->putDaily($data, '日报');
    }

    public function getCnt(string $orgId, array $house)
    {
        $hArr = "'".implode("','", $house)."'";

        if (in_array('D', $house)){
            //外租
            $sql = "SELECT 
            SUM(CASE WHEN SEX = 1 AND BP_STATUS = 'UNUSED' AND BP_TYPE <> 'MISC' then 1 else 0 end) 男员工未住,
            SUM(CASE WHEN SEX = 1 AND BP_STATUS = 'USED' AND BP_TYPE <> 'MISC' then 1 else 0 end) 男员工已住,
            SUM(CASE WHEN SEX = 0 AND BP_STATUS = 'USED' AND BP_TYPE <> 'MISC' then 1 else 0 end) 女员工已住,
            SUM(CASE WHEN SEX = 0 AND BP_STATUS = 'UNUSED' AND BP_TYPE <> 'MISC' then 1 else 0 end) 女员工未住,
            SUM(CASE WHEN SEX = 1 AND BP_STATUS = 'USED' AND BP_TYPE = 'MISC' then 1 else 0 end) 男员工杂物,
            SUM(CASE WHEN SEX = 0 AND BP_STATUS = 'UNUSED' AND BP_TYPE = 'MISC' then 1 else 0 end) 女员工杂物,
            COUNT(B_ID) 床位总数,
            COUNT(DISTINCT ID) 房间总数 
            FROM (
            SELECT a.*,b.* FROM (
            SELECT p.ID,p.NO,p.LINK_TYPE,p.`STATUS`,SUBSTRING(SUBSTRING_INDEX(FIELD_VALUE,':',-1),1,1) SEX 
            FROM dor_place p
            LEFT JOIN dor_place_prop pp ON p.NO = pp.FIELD_NAME
            WHERE pp.FIELD_VALUE IS NOT NULL AND p.HOUSE_TYPE IN ($hArr) 
            AND p.TYPE='ROOM' AND p.ORG_ID='{$orgId}' AND DELETE_TIME IS NULL) a 
            LEFT JOIN (
            SELECT pr.A_ID,bp.NO BP_NO,pr.B_ID,bp.STATUS BP_STATUS,bp.LINK_TYPE BP_TYPE 
            FROM dor_place_relation pr 
            LEFT JOIN dor_place bp ON pr.B_ID=bp.ID 
            WHERE pr.A_ID IS NOT NULL 
            AND bp.TYPE='BED' AND bp.ORG_ID='{$orgId}' AND DELETE_TIME IS NULL) b ON a.ID = b.A_ID 
            WHERE b.A_ID IS NOT NULL) c";
        } else {
            //厂内
            $sql = "SELECT 
            LINK_TYPE,
            SUM(CASE WHEN SEX = 1 AND BP_STATUS = 'UNUSED' AND BP_TYPE <> 'MISC' then 1 else 0 end) 男员工未住,
            SUM(CASE WHEN SEX = 1 AND BP_STATUS = 'USED' AND BP_TYPE <> 'MISC' then 1 else 0 end) 男员工已住,
            SUM(CASE WHEN SEX = 0 AND BP_STATUS = 'USED' AND BP_TYPE <> 'MISC' then 1 else 0 end) 女员工已住,
            SUM(CASE WHEN SEX = 0 AND BP_STATUS = 'UNUSED' AND BP_TYPE <> 'MISC' then 1 else 0 end) 女员工未住,
            SUM(CASE WHEN SEX = 1 AND BP_STATUS = 'USED' AND BP_TYPE = 'MISC' then 1 else 0 end) 男员工杂物,
            SUM(CASE WHEN SEX = 0 AND BP_STATUS = 'UNUSED' AND BP_TYPE = 'MISC' then 1 else 0 end) 女员工杂物,
            COUNT(B_ID) 床位总数,
            COUNT(DISTINCT ID) 房间总数 
            FROM (
            SELECT a.*,b.* FROM (
            SELECT IF(p.LINK_TYPE IN (4,6,11,13,14),99,p.LINK_TYPE) LINK_TYPE,p.ID,p.NO,p.`STATUS`,SUBSTRING(SUBSTRING_INDEX(FIELD_VALUE,':',-1),1,1) SEX 
            FROM dor_place p
            LEFT JOIN dor_place_prop pp ON p.NO = pp.FIELD_NAME
            WHERE pp.FIELD_VALUE IS NOT NULL AND p.HOUSE_TYPE IN ($hArr) 
            AND p.TYPE='ROOM' AND p.ORG_ID='{$orgId}' AND DELETE_TIME IS NULL) a 
            LEFT JOIN (
            SELECT pr.A_ID,bp.NO BP_NO,pr.B_ID,bp.STATUS BP_STATUS,bp.LINK_TYPE BP_TYPE 
            FROM dor_place_relation pr 
            LEFT JOIN dor_place bp ON pr.B_ID=bp.ID 
            WHERE pr.A_ID IS NOT NULL 
            AND bp.TYPE='BED' AND bp.ORG_ID='{$orgId}' AND DELETE_TIME IS NULL) b ON a.ID = b.A_ID 
            WHERE b.A_ID IS NOT NULL) c 
            GROUP BY LINK_TYPE";
        }

            return Db::query($sql);
    }

    public function repairList(string $orgId, array $param)
    {
        $object = $this->repairModel;

        if (!empty($orgId)) {
            $object->where("ORG_ID", $orgId);
        }
        if (!empty($param['START'])) {
            $object->where("CREATE_TIME", '>=', $param['START']);
        }
        if (!empty($param['END'])) {
            $object->where("CREATE_TIME", '<=', date('Y-m-d 23:59:59', strtotime($param['END'])));
        }
        if (!empty($param['PERSON_ID'])) {
            $object->where("PERSON_ID", 'like', '%'.$param['PERSON_ID'].'%');
        }
        if (!empty($param['ROOM_NO'])) {
            $object->where("ROOM_NO", 'like', '%'.$param['ROOM_NO'].'%');
        }
        if (!empty($param['NAME'])) {
            $object->where("NAME", 'like', '%'.$param['NAME'].'%');
        }

        $list = $object
            ->order('CREATE_TIME', 'desc')
            ->paginate(['list_rows' => $param['page_size'], 'page' => $param['page']])
            ->toArray();

        return $list;
    }

    public function repairAdd(string $orgId, array $param)
    {
        $param['ORG_ID'] = $orgId;

        $cDate = $this->checkinModel
            ->alias('cr')
            ->join('dor_place p', 'p.ID=cr.ROOM_ID')
            ->where('cr.PERSON_ID', $param['PERSON_ID'])
            ->where('p.NO', $param['ROOM_NO'])
            ->where('p.TYPE', 'ROOM')
            ->whereIn('cr.STATE',['CHECKIN','WAIT_CHECKOUT'])
            ->order('cr.ID', 'DESC')
            ->value('CHECKIN_DATE');
        $param['CHECKIN_DATE'] = $cDate ?? date('Y-m-d H:i:s');

        $rs = $this->repairModel->allowField(true)->save($param);
        if (!$rs) {
            app_exception('操作失败');
        }

        return true;
    }

    public function repairEdit(array $param)
    {
        $info = $this->repairModel->where('ID',$param['ID'])->find();
        if (empty($info)) {
            app_exception('数据异常请重试');
        }
        unset($param['ID']);
        $cDate = $this->checkinModel
            ->alias('cr')
            ->join('dor_place p', 'p.ID=cr.ROOM_ID')
            ->where('cr.PERSON_ID', $param['PERSON_ID'])
            ->where('p.NO', $param['ROOM_NO'])
            ->where('p.TYPE', 'ROOM')
            ->whereIn('cr.STATE',['CHECKIN','WAIT_CHECKOUT'])
            ->order('cr.ID', 'DESC')
            ->value('CHECKIN_DATE');
        $param['CHECKIN_DATE'] = $cDate ?? '';

        $rs = $info->allowField(true)->save($param);
        if (!$rs) {
            app_exception('操作失败');
        }

        return true;
    }

    public function repairDel(string $id)
    {
        $info = $this->repairModel->where('ID',$id)->find();
        if (empty($info)) {
            app_exception('数据异常请重试');
        }

        $rs = $info->delete();
        if (!$rs) {
            app_exception('操作失败');
        }

        return true;
    }

    public function exportRepair(string $orgId, array $param)
    {
        $object = $this->repairModel;

        if (!empty($orgId)) {
            $object->where("ORG_ID", $orgId);
        }
        if (!empty($param['START'])) {
            $object->where("CREATE_TIME", '>=', $param['START']);
        }
        if (!empty($param['END'])) {
            $object->where("CREATE_TIME", '<=', date('Y-m-d 23:59:59', strtotime($param['END'])));
        }
        if (!empty($param['PERSON_ID'])) {
            $object->where("PERSON_ID", 'like', '%'.$param['PERSON_ID'].'%');
        }
        if (!empty($param['ROOM_NO'])) {
            $object->where("ROOM_NO", 'like', '%'.$param['ROOM_NO'].'%');
        }
        if (!empty($param['NAME'])) {
            $object->where("NAME", 'like', '%'.$param['NAME'].'%');
        }

        $list = $object
            ->order('CREATE_TIME', 'asc')
            ->select();
        $list = collection($list)->toArray();

        $data = [];
        foreach ($list as $v){
            $data[] = [
                'ROOM_NO' => $v['ROOM_NO'],
                'PERSON_ID' => $v['PERSON_ID'],
                'NAME' => $v['NAME'],
                'CHECKIN_DATE' => $v['CHECKIN_DATE'],
                'CREATE_TIME' => $v['CREATE_TIME'],
                'DEPT_NAME' => $v['DEPT_NAME'],
                'ITEM' => $v['ITEM'],
                'RESULT' => $v['RESULT'],
                'AMOUNT' => bcdiv($v['AMOUNT'], 100, 2),
                'REMARK' => $v['REMARK'],
            ];
        }

        //上传excel
        $header = ['房间号','工号','姓名','入住日期','提交日期','车间/部门','事项','维修结果','费用','备注'];
        return CommonService::instance()->putExcel($header, $data, date('Y-m-d').'房间列表');
    }

    public function lightList(string $orgId, string $month)
    {
        $LIST = $this->lightModel
            ->field('HOUSE,NUM,LIVE_NUM,EMPTY_NUM,GREEN,YELLOW,RED,FIX_NUM,FIX_RATIO,REMARK')
            ->where('ORG_ID',$orgId)
            ->where('MONTH',$month)
            ->select();
        $LIST = collection($LIST)->toArray();
        $houseT = $this->configModel->getConf('06', 'HOUSE_TYPE');

        if (!empty($LIST)) {
            $EXPLAIN = $this->lightExpModel
                ->where('ORG_ID',$orgId)
                ->where('MONTH',$month)
                ->value('EXPLAIN');

            foreach ($LIST as &$val) {
                $val['HOUSE_TEXT'] = $houseT[$val['HOUSE']];
                $checks = $val['GREEN'] + $val['YELLOW'] + $val['RED'];
                $ratio = 0;
                if ($checks > 0) {
                    $ratio = bcmul(bcdiv($val['GREEN'] + $val['YELLOW'], $checks, 2), 100, 2);
                }
                $val['CHECK_ROOM'] = $checks;
                $val['ST_RATIO'] = $ratio;
            }
        } else {
            $LIST = $this->lightPre($orgId);
            $EXPLAIN = '';
        }



        return compact('LIST','EXPLAIN');
    }

    public function lightPre(string $orgId)
    {
        $sql = "SELECT 
            HOUSE_TYPE HOUSE,
            COUNT(*) NUM,
            SUM(CASE WHEN STATUS <> 'EMPTY' then 1 else 0 end) LIVE_NUM,
            SUM(CASE WHEN STATUS = 'EMPTY' then 1 else 0 end) EMPTY_NUM 
            FROM dor_place 
            WHERE TYPE='ROOM' AND ORG_ID = '{$orgId}' AND DELETE_TIME IS NULL 
            GROUP BY HOUSE_TYPE 
            ORDER BY HOUSE_TYPE";

        $list = Db::query($sql);
        $houseT = $this->configModel->getConf('06', 'HOUSE_TYPE');

        foreach ($list as &$val) {
            $val['HOUSE_TEXT'] = $houseT[$val['HOUSE']];
            $val['GREEN'] = 0;
            $val['YELLOW'] = 0;
            $val['RED'] = 0;
            $val['FIX_NUM'] = 0;
            $val['FIX_RATIO'] = (float)0;
            $val['REMARK'] = '';
            $val['CHECK_ROOM'] = 0;
            $val['ST_RATIO'] = 0;
        }

        return $list;
    }

    public function lightSave(string $orgId, string $month, array $data, $explain='')
    {
        Db::startTrans();
        try {
            //新增说明
            if (!empty($explain)) {
                $exp = $this->lightExpModel
                    ->where('ORG_ID',$orgId)
                    ->where('MONTH',$month)
                    ->find();
                if (!empty($exp)) {
                    $expId = $exp['ID'];
                    $exp->save(['EXPLAIN' => $explain]);
                } else {
                    $expId = $this->lightExpModel
                        ->insertGetId([
                            'ORG_ID' => $orgId,
                            'MONTH' => $month,
                            'EXPLAIN' => $explain,
                            'CREATE_TIME' => date('Y-m-d H:i:s'),
                        ]);
                }
            }
            //三灯数据
            $lightD = $this->lightModel
                ->where('ORG_ID',$orgId)
                ->where('MONTH',$month)
                ->column('ID','HOUSE');

            foreach ($data as &$val) {
                $val['ORG_ID'] = $orgId;
                $val['MONTH'] = date('Y-m', strtotime($month));
                !empty($expId) && $val['EXP_ID'] = $expId;
                !empty($lightD[$val['HOUSE']]) && $val['ID'] = $lightD[$val['HOUSE']];
            }

            $rs = $this->lightModel->allowField(true)->replace()->saveAll($data);
            if ($rs === false) {
                throw new Exception('操作失败，请稍后再试');
            }
            Db::commit();
            return true;
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }

    }
}