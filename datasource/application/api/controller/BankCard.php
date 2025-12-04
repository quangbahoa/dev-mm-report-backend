<?php
namespace app\api\controller;
use app\api\controller\Common;
use app\api\model\Common as CommonModel;
use app\Service\BankCardService;
use app\Service\LockService;
use think\Db;
use app\api\model\BankCard as BackCardModel;

class BankCard extends Common{
    /**
     * 银行卡列表
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function index(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess'],$tokenRes['data']);
	    }else{
		    $userId = $tokenRes['user_id'];
	    }
        $cards = Db::name('bank_card')->where('user_id',$userId)->field('id,name,telephone,card_number,bank_name')->select();
        if($cards){
            foreach ($cards as &$card){
                $card['card_number'] = format_bankcard_no($card['card_number']);
            }
        }
        datamsg(200,'获取信息成功',$cards);
    }

    /**
     * 添加编辑银行卡
     * @param $name，持卡人姓名
     * @param $card_number，银行卡号
     * @param $bank_id，银行id
     * @param $card_id，银行卡id
     * @return void
     */
    public function saveBank(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess'],$tokenRes['data']);
	    }else{
		    $userId = $tokenRes['user_id'];
	    }

        $lock_key = 'bank_card:save:'.$userId;
        LockService::checkLock($lock_key, 3);

	    $bankCardModel = new BackCardModel();
//	    $card = $bankCardModel->getBankCardInfo($userId);
//	    if($card){
//	    	datamsg(400,'您已绑定银行卡，暂支持绑定一张银行卡');
//	    }

        $data['name'] = trim(input('post.name'));
        $data['card_number'] = trim(input('post.card_number'));
        $data['bank_id'] = (int)input('post.bank_id');

        $validate = $this->validate($data, 'BankCard');
        if ($validate !== true) {
            datamsg(400, $validate);
        }

        $bank = Db::name('bank')->where('id', $data['bank_id'])->find();
        if($bank == null){
            datamsg(400,'银行信息错误');
        }

        $result = BankCardService::checkCardNumber($data['card_number'], $bank);
        if ($result !== true){
            datamsg(400, $result);
        }

        $data['bank_name'] = $bank['title'];
        $data['user_id'] = $userId;
        if($data['card_id']){
            $card_id = $data['card_id'];
            $card = Db::name('bank_card')->where('id', '<>', $card_id)->where('card_number', $data['card_number'])->find();
            if ($card) {
                datamsg(400,'银行卡号已存在');
            }
            unset($data['card_id']);
            $result = $bankCardModel->update($data,['id'=>$card_id],true);
        }else{
            $card = Db::name('bank_card')->where('card_number', $data['card_number'])->find();
            if ($card) {
                datamsg(400,'银行卡号已存在');
            }
            $result = $bankCardModel->allowField(true)->save($data);
        }

        $result ? datamsg(200,'添加银行卡成功'): datamsg(400,'添加银行卡失败');
    }

    /**
     * 解绑银行卡
     * @param $card_id，银行卡id
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function deletecard()
    {
	    $tokenRes = $this->checkToken();
	    if ($tokenRes['status'] == 400) {
		    datamsg(400, $tokenRes['mess'], $tokenRes['data']);
	    } else {
		    $userId = $tokenRes['user_id'];
	    }
	    if (!input('post.card_id')) {
		    datamsg(400, '缺少银行卡信息，解绑失败', array('status' => 400));
	    }
	    $card_id = input('post.card_id');
	    $cards   = Db::name('bank_card')->where('user_id', $userId)->where('id', $card_id)->find();
	    if (!$cards) {
		    datamsg(400, '缺少银行卡信息，解绑失败', array('status' => 400));
	    }
		    $count = Db::name('bank_card')->where('id', $card_id)->where('user_id', $userId)->delete();
		    if ($count > 0) {
			    datamsg(200, '解绑成功', array('status' => 200));
		    } else {
			    datamsg(400, '解绑失败', array('status' => 400));
		    }

    }

    /**
     * 获取银行列表
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getBankList(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $list = BankCardService::getBankList(BankCardService::CLIENT_USER);
        datamsg(200, '操作成功', $list);
    }

    /**
     * 获取银行卡信息
     * @param $card_id，银行卡id
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getBankInfo(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $card_id = input('post.card_id');
        if (!$card_id) {
            datamsg(400, '缺少银行卡信息，解绑失败', array('status' => 400));
        }
        $bankInfo = Db::name('bank_card')->where(['id'=>$card_id])->find();
        datamsg(200, '操作成功', $bankInfo);
    }
}
