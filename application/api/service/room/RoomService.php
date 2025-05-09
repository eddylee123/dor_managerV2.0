<?php
namespace app\api\service\room;

use app\api\model\config\Config;
use app\api\model\place\Place;
use app\api\model\place\PlaceProp;
use app\api\model\place\PlaceRelation;
use app\api\model\record\CheckinRecord;
use app\api\service\api\CommonService;
use app\api\service\BaseService;
use app\api\service\user\CheckinService;
use think\Db;
use think\Exception;

class RoomService extends BaseService
{
    protected $placeModel;
    protected $placePropModel;
    protected $placeRelModel;
    protected $configModel;
    protected $checkinModel;

    const placeField = 'ID,NO,NAME,SEQ,ORG_ID,LINK_TYPE,HOUSE_TYPE,STATUS';

    public function __construct()
    {
        $this->placeModel = new Place();
        $this->placePropModel = new PlaceProp();
        $this->placeRelModel = new PlaceRelation();
        $this->configModel = new Config();
        $this->checkinModel = new CheckinRecord();
    }

    public function roomList(string $orgId, array $param)
    {
        $object = $this->placeModel
            ->where("TYPE","ROOM");

        if (!empty($orgId)) {
            $object->where("ORG_ID", $orgId);
        }
        if (!empty($param['NO'])) {
            $object->where("NO",'like', '%'.$param['NO'].'%');
        }
        if (!empty($param['LINK_TYPE'])) {
            $object->where("LINK_TYPE", $param['LINK_TYPE']);
        }
        if (!empty($param['HOUSE_TYPE'])) {
            $param['HOUSE_TYPE'] = substr($param['HOUSE_TYPE'], 0, 1);
            $object->where("HOUSE_TYPE", $param['HOUSE_TYPE']);
        }
        if (!empty($param['FLOOR'])) {
            $propObj = $this->placePropModel;
            foreach ($param['FLOOR'] as $val) {
                $propObj->whereOr("json_extract(FIELD_VALUE, '$.FLOOR') = '{$val}'");
            }
            $propArr = $propObj->column('FIELD_NAME');
            $object->whereIn("NO", $propArr);
        }
        if (!empty($param['STATUS'])) {
            $object->where("STATUS", $param['STATUS']);
        }

        $list = $object
            ->field(self::placeField)
            ->order('SEQ')
            ->paginate(['list_rows' => $param['page_size'], 'page' => $param['page']])
            ->toArray();
        //房型
        $roomType = $this->configModel->getConf($orgId, "ROOM_TYPE");
        //可用床位数
        $roomIds = array_column($list['data'], 'ID');
        $bedList = $this->placeModel
            ->alias('a')
            ->join('dor_place_relation b', "a.ID=b.B_ID")
            ->where('a.TYPE', 'BED')
            ->where('a.LINK_TYPE','<>', 'MISC')
            ->whereIn('b.A_ID', $roomIds)
            ->field('b.A_ID,a.ID BED_ID,a.NO,a.NAME,a.LINK_TYPE,a.STATUS')
            ->select();
        $bedList = collection($bedList)->toArray();
        $bedArr = $bedCnt = $bedInfo = [];
        foreach ($bedList as $val) {
            $bedArr[$val['A_ID']][] = $val;
        }

        foreach ($bedArr as $roomId => $v) {
            $unused = array_filter($v, function ($item){
               return $item['STATUS'] == 'UNUSED';
            });
            $bedCnt[$roomId] = [
                'ALL' => count($v),
                'NUM' => count($unused),
            ];
            $bedInfo[$roomId] = array_values($unused);
        }

        //其他配置
        $roomNos = array_column($list['data'], 'NO');
        $prop = $this->placePropModel
            ->whereIn('FIELD_NAME',$roomNos)
            ->column('FIELD_VALUE','FIELD_NAME');

        foreach ($list['data'] as &$v){
            $cnt = $bedCnt[$v['ID']] ?? [];

            $v['ROOM_TYPE'] = $roomType[$v['LINK_TYPE']] ?? '';
            $v['BED_ALL'] = $cnt['ALL'] ?? 0;
            $v['BED_NUM'] = $cnt['NUM'] ?? 0;
            $v['BED_INFO'] = $bedInfo[$v['ID']] ?? [];
            $v['PROP'] = $prop[$v['NO']] ?? [];
        }

        return $list;
    }

    public function roomInfo(int $roomId)
    {
        $room = $this->placeModel
            ->field(self::placeField)
            ->find($roomId);
        if (empty($room)) {
            return [];
        }

        $bed = $this->placeModel
            ->field('a.ID,NO,NAME,SEQ,ORG_ID,LINK_TYPE,HOUSE_TYPE,STATUS')
            ->alias('a')
            ->join('dor_place_relation b', "a.ID=b.B_ID")
            ->where('a.TYPE', 'BED')
            ->where('b.A_ID', $roomId)
            ->select();
        $bed = collection($bed)->toArray();

        $prop = $this->placePropModel->getConf($room['NO']);

        $data['ROOM'] = $room;
        $data['BED'] = $bed;
        $data['KEYS_NUM'] = $prop['KEYS_NUM'] ?? 0;
        $data['SEX'] = $prop['SEX'] ?? 0;
        $data['FLOOR'] = $prop['FLOOR'] ?? '';
        //房间当前使用钥匙数
        $userKey = $this->checkinModel
            ->where('ROOM_ID', $roomId)
            ->whereIn('STATE', ['WAIT_CHECKIN','CHECKIN','WAIT_CHECKOUT'])
            ->sum('ASSIGN_KEYS');
        //房间当前使用钥匙数
        $data['UNUSED_KEYS'] = $data['KEYS_NUM'] - $userKey;

        return $data;
    }

    public function addRoom(array $paramRoom, array $paramBed, array $paramProp)
    {
        Db::startTrans();
        try {
            //房间
            $roomIn = $this->placeModel->where(['NO'=>$paramRoom['NO']])->value('ID');
            if (!empty($roomIn)) {
                throw new Exception('房间编号不能重复');
            }
            $time = date("Y-m-d H:i:s");
            $paramRoom['TYPE'] = 'ROOM';
            $paramRoom['STATUS'] = 'EMPTY';
            $paramRoom['CREATE_TIME'] = $time;
            $roomId = $this->placeModel->insertGetId($paramRoom);
            if (!$roomId) {
                throw new Exception('房间操作失败');
            }
            //床位
            $relData = [];
            if (!empty($paramBed)) {
                foreach ($paramBed as $v) {
                    $v['TYPE'] = 'BED';
                    $v['STATUS'] = 'UNUSED';
                    $v['CREATE_TIME'] = $time;
                    $v['ORG_ID'] = $paramRoom['ORG_ID'];
                    $v['HOUSE_TYPE'] = $paramRoom['HOUSE_TYPE'];
                    $bedId = $this->placeModel->insertGetId($v);
                    if (!$bedId) {
                        throw new Exception('床位操作失败');
                    }
                    array_push($relData, [
                        'A_ID' => $roomId,
                        'B_ID' => $bedId,
                        'RELATION_TYPE' => 'ROOM_BED',
                    ]);
                }
            }
            if (!empty($relData)) {
                $rs1 = $this->placeRelModel->saveAll($relData);
                if (!$rs1) {
                    throw new Exception('床位数据关联失败');
                }
            }
            //其他
            if (!empty($paramProp)) {
                $rs2 = $this->placePropModel->saveRoomProp($paramRoom['NO'], $paramProp);
                if ($rs2 === false) {
                    throw new Exception('房间数据关联失败');
                }
            }
            Db::commit();
            return $roomId;
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }
    }

    public function editRoom(array $paramRoom, array $paramBed, array $paramProp)
    {
        Db::startTrans();
        try {
            //房间
            $time = date("Y-m-d H:i:s");
            $roomId = $paramRoom['ID'];
            unset($paramRoom['ID']);
            $room = $this->placeModel->find($roomId);
            if (empty($room)) {
                throw new Exception('系统异常');
            }
            $rs0 = $room->save($paramRoom);
            if ($rs0 === false) {
                throw new Exception('房间操作失败');
            }
            //床位
            $relData = $bedUp = [];
            if (!empty($paramBed)) {
                $bed = $this->placeModel
                    ->alias('a')
                    ->join('dor_place_relation b', "a.ID=b.B_ID")
                    ->where('a.TYPE', 'BED')
                    ->where('b.A_ID', $roomId)
                    ->column('a.ID','a.NO');
                $bedIds = array_values($bed);
                //是否存在删除
                $diff = array_diff($bedIds, array_column($paramBed, 'ID'));
                if (!empty($diff)) {
                    //查询是否有入住
                    $checkBed = $this->checkinModel
                        ->whereIn('BED_ID', $diff)
                        ->whereIn('STATE', ['WAIT_CHECKIN','CHECKIN','WAIT_CHECKOUT'])
                        ->column('BED_ID','ID');
                    if (!empty($checkBed)) {
                        app_exception('当前床位使用中，暂无法编辑');
                    }
                    //删除
                    $this->placeModel->whereIn('ID', $diff)->delete();
                    $this->placeRelModel->whereIn('B_ID', $diff)->delete();
                }
                foreach ($paramBed as $v) {
                    if (empty($v['ID'])) {
                        //新增
                        $v['TYPE'] = 'BED';
                        $v['STATUS'] = 'UNUSED';
                        $v['CREATE_TIME'] = $time;
                        $v['ORG_ID'] = $paramRoom['ORG_ID'];
                        $v['HOUSE_TYPE'] = $paramRoom['HOUSE_TYPE'];
                        $bedId = $this->placeModel->insertGetId($v);
                        if (!$bedId) {
                            throw new Exception('床位操作失败');
                        }
                        array_push($relData, [
                            'A_ID' => $roomId,
                            'B_ID' => $bedId,
                            'RELATION_TYPE' => 'ROOM_BED',
                        ]);
                    } else {
                        //更新
                        $bedUp[] = $v;
                    }
                    if (!empty($bedUp)) {
                        $bedSave = $this->placeModel->saveAll($bedUp);
                        if ($bedSave === false) {
                            throw new Exception('床位更新失败');
                        }
                        //房间状态更新
                        CheckinService::instance()->upRoomStatus($roomId);
                    }
                }
            }
            if (!empty($relData)) {
                $rs1 = $this->placeRelModel->saveAll($relData);
                if ($rs1 === false) {
                    throw new Exception('床位数据关联失败');
                }
            }
            //其他
            if (!empty($paramProp)) {
                $rs2 = $this->placePropModel->saveRoomProp($paramRoom['NO'], $paramProp);
                if ($rs2 === false) {
                    throw new Exception('房间数据关联失败');
                }
            }
            Db::commit();
            return $roomId;
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }
    }

    public function delRoom(int $roomId)
    {
        Db::startTrans();
        try {
            //房间
            $room = $this->placeModel->find($roomId);
            if (empty($room)) {
                throw new Exception('系统异常');
            }
            if ($room['STATUS'] != 'EMPTY') {
                throw new Exception('当前房间未清空，禁止删除');
            }
            $rs0 = $this->placeModel->destroy($roomId);
            if (!$rs0) {
                throw new Exception('房间操作失败');
            }
            //床位
            $bed = $this->placeModel
                ->alias('a')
                ->join('dor_place_relation b', "a.ID=b.B_ID")
                ->where('a.TYPE', 'BED')
                ->where('b.A_ID', $roomId)
                ->column('a.ID');
            if (count($bed) > 0) {
                //删除
//                $this->placeRelModel
//                    ->whereIn('B_ID', array_values($bed))
//                    ->delete();
                $rs1 = $this->placeModel->destroy($bed);
                if (!$rs1) {
                    throw new Exception('床位操作失败');
                }
            }
            //其它
            $prop = $this->placePropModel
                ->where('FIELD_NAME', $room['NO'])
                ->find();
            if ($prop) {
                $rs2 = $prop->delete();
                if (!$rs2) {
                    throw new Exception('房间数据操作失败');
                }
            }

            Db::commit();
            return $roomId;
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }
    }

    public function export(string $orgId, array $param)
    {
        $object = $this->placeModel
            ->where("TYPE","ROOM");

        if (!empty($orgId)) {
            $object->where("ORG_ID", $orgId);
        }
        if (!empty($param['NO'])) {
            $object->where("NO", $param['NO']);
        }
        if (!empty($param['LINK_TYPE'])) {
            $object->where("LINK_TYPE", $param['LINK_TYPE']);
        }
        if (!empty($param['HOUSE_TYPE'])) {
            $object->where("HOUSE_TYPE", $param['HOUSE_TYPE']);
        }
        if (!empty($param['STATUS'])) {
            $object->where("STATUS", $param['STATUS']);
        }

        $list = $object
            ->field(self::placeField)
            ->order('SEQ')
            ->select();
        $list = collection($list)->toArray();

        //房型
        $roomType = $this->configModel->getConf($orgId, "ROOM_TYPE");
        //状态
        $roomMap = $this->placeModel->roomMap;
        //床位数
        $roomIds = array_column($list, 'ID');
        $bedCnt = $this->placeModel
            ->field('b.A_ID,a.LINK_TYPE,count(*) CNT')
            ->alias('a')
            ->join('dor_place_relation b', "a.ID=b.B_ID")
            ->where('a.TYPE', 'BED')
            ->where('a.STATUS', 'UNUSED')
            ->whereIn('b.A_ID', $roomIds)
            ->group('b.A_ID,a.LINK_TYPE')
            ->select();
        $bedCnt = collection($bedCnt)->toArray();

        $bedArr = [];
        foreach ($bedCnt as $v) {
            $bedArr[$v['A_ID']][] = $v;
        }

        $data = [];
        foreach ($list as $v){
            $bedNum = $bedArr[$v['ID']] ?? [];
            $v['ROOM_TYPE'] = $roomType[$v['LINK_TYPE']] ?? '';
            $v['BED_NUM'] = array_sum(array_column($bedNum, 'CNT'));
            $v['BED_INFO'] = $bedNum;

            $data[] = [
                'NAME' => $v['NAME'],
                'HOUSE_TYPE' => $v['HOUSE_TYPE'],
                'ROOM_TYPE' => $roomType[$v['LINK_TYPE']] ?? '',
                'STATUS' => $roomMap[$v['STATUS']] ?? '',
                'BED_NUM' => array_sum(array_column($bedNum, 'CNT')),
            ];
        }

        //上传excel
        $header = ['房间号','楼栋号','房间类型','状态','可用床位'];
        return CommonService::instance()->putExcel($header, $data, date('Y-m-d').'房间列表');
    }


}