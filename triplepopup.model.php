<?php
/* 팝업 플레이 (triplepopup) v3.9.0 · 2026-11-15 · 플레이웹 playwebon.com */
class triplepopupModel extends triplepopup
{
    function init() {}

    /** 프론트(팝업 화면)용 설정: 접속 언어에 맞는 하단 버튼·로그인 문구(ui)를 붙여 돌려준다 (lang/*.php) */
    function getFrontConfig()
    {
        Context::loadLang(_XE_PATH_ . 'modules/triplepopup/lang');
        $config = $this->getPopupConfig();
        $config->ui = new stdClass();
        foreach (array('today_close', 'days_close', 'close', 'prev', 'next', 'banner_close', 'login_open', 'login_fold', 'sns_login', 'user_id', 'password', 'keep_login', 'login', 'signup', 'need_idpw', 'login_unavailable', 'login_failed') as $key) {
            $config->ui->{$key} = Context::getLang('tp_' . $key);
        }
        // ZZAN 소셜 로그인에서 활성화한 서비스만 SNS 로그인 영역에 표시 (모듈이 없으면 빈 값 = 표시 안 함)
        $config->sns_services = class_exists('\\Rhymix\\Modules\\Zzan_snslogin\\Base')
            ? implode(',', array_intersect(array('naver', 'kakao', 'google'), (array)\Rhymix\Modules\Zzan_snslogin\Base::getConfig()->sns_services))
            : '';
        return $config;
    }

    /**
     * ZZAN 소셜 로그인(zzan_snslogin) 모듈 설치 여부.
     * 팝업이 불러오는 위젯 스크립트(js/widget.js)까지 있어야 설치된 것으로 본다.
     */
    function isSnsLoginInstalled()
    {
        static $installed = null;
        if ($installed === null) {
            $installed = is_file(_XE_PATH_ . 'modules/zzan_snslogin/js/widget.js');
        }
        return $installed;
    }

    function getPopupConfig()
    {
        $oModuleModel = getModel('module');
        $config = $oModuleModel->getModuleConfig('triplepopup');
        if (!$config) $config = new stdClass();
        if (empty($config->slide_interval)) $config->slide_interval = 3;
        if (empty($config->is_active))      $config->is_active = 'Y';
        if (empty($config->slot_order))      $config->slot_order = '1,2,3,4,5,6';
        // 카드 가로 폭: 0 = 가로 배너 수에 맞춰 자동, 180~900 = 직접 지정한 폭(px)
        $config->popup_width = isset($config->popup_width) ? ((int)$config->popup_width > 0 ? max(180, min(900, (int)$config->popup_width)) : 0) : 0;
        if (empty($config->close_days))      $config->close_days = 1;
        if (empty($config->auto_close))      $config->auto_close = 0;
        if (!isset($config->target_mids) || !is_array($config->target_mids)) $config->target_mids = array();
        if (!in_array($config->module_sort ?? '', array('title', 'mid', 'created'), true)) $config->module_sort = 'title';
        // 팝업 비율: 선택한 적이 없으면 auto (이미지 원본 비율 그대로 — 기존 동작)
        if (!isset($config->popup_ratio) || !in_array($config->popup_ratio, $this->getRatioList(), true)) $config->popup_ratio = 'auto';
        $cols = isset($config->popup_cols) ? (int)$config->popup_cols : 3;
        $config->popup_cols = ($cols >= 1 && $cols <= 4) ? $cols : 3;
        $effect = isset($config->popup_effect) ? (int)$config->popup_effect : 1;
        $config->popup_effect = ($effect >= 1 && $effect <= self::EFFECT_COUNT) ? $effect : 1;
        return $config;
    }

    /**
     * 사이트의 기본(메인) 모듈 mid. 현재 사이트 정보 → 기본 사이트 정보 순으로 조회.
     */
    function _getDefaultMid()
    {
        $info = Context::get('site_module_info');
        if ($info && isset($info->mid) && (string)$info->mid !== '') {
            return (string)$info->mid;
        }
        $oModuleModel = getModel('module');
        if (method_exists($oModuleModel, 'getSiteInfo')) {
            $site = $oModuleModel->getSiteInfo(0);
            if ($site && isset($site->mid) && (string)$site->mid !== '') {
                return (string)$site->mid;
            }
        }
        return '';
    }

    /**
     * 사이트의 전체 모듈(mid) 목록을 팝업 노출 대상 선택용으로 반환.
     * 각 항목: mid, module(타입), module_type(대문자), title(표시명), checked(현재 선택 여부), is_main(메인 여부)
     * 정렬: 메인 모듈을 항상 첫 번째에 두고, 나머지는 설정(module_sort)에 따라 제목순/이름순(mid)/생성순.
     */
    function getTargetModuleList()
    {
        $config   = $this->getPopupConfig();
        $selected = array();
        foreach ((array)$config->target_mids as $m) { $selected[(string)$m] = true; }

        $default_mid  = $this->_getDefaultMid();
        $oModuleModel = getModel('module');
        $mid_list = $oModuleModel->getMidList();

        $list = array();
        if (is_array($mid_list)) {
            foreach ($mid_list as $mid => $info) {
                $row = new stdClass();
                $row->mid         = (string)$mid;
                $row->module_srl  = isset($info->module_srl) ? (int)$info->module_srl : 0;
                $row->module      = isset($info->module) ? (string)$info->module : '';
                $row->module_type = strtoupper($row->module);
                // 관리자 현재 언어에 맞는 브라우저 제목으로 표시. 다국어 문구가 없으면 mid 사용
                $title = trim($this->resolveLangText(isset($info->browser_title) ? $info->browser_title : ''));
                if ($title === '' || strpos($title, '$user_lang->') === 0) $title = $row->mid;
                $row->title   = $title;
                $row->checked = isset($selected[$row->mid]);
                $row->is_main = ($default_mid !== '' && $row->mid === $default_mid);
                $list[] = $row;
            }
        }

        // 메인 모듈을 항상 맨 앞에, 그 외는 설정한 기준(제목순·이름순·생성순)으로 정렬
        $sort = $config->module_sort;
        usort($list, function ($a, $b) use ($sort) {
            if ($a->is_main !== $b->is_main) return $a->is_main ? -1 : 1;
            if ($sort === 'mid') return strcasecmp($a->mid, $b->mid);
            if ($sort === 'created') return $a->module_srl - $b->module_srl;
            return strcasecmp($a->title, $b->title);
        });
        return $list;
    }

    /**
     * 배너 표시 순서. config에 저장된 slot_number 순서를 1~6의 유효한 순열로 정규화하여 반환.
     */
    function getSlotOrder()
    {
        $config = $this->getPopupConfig();
        $raw    = isset($config->slot_order) ? (string)$config->slot_order : '';
        $order  = array();
        foreach (explode(',', $raw) as $n) {
            $n = (int)trim($n);
            if ($n >= 1 && $n <= 6 && !in_array($n, $order, true)) {
                $order[] = $n;
            }
        }
        // 누락된 번호는 뒤에 채워 항상 1~6 전체를 포함
        for ($i = 1; $i <= 6; $i++) {
            if (!in_array($i, $order, true)) $order[] = $i;
        }
        return $order;
    }

    /**
     * 현재 페이지에 노출할 배너 목록.
     * $moduleSrl: 현재 페이지의 모듈 번호, $mid: 현재 페이지의 mid (null 이면 페이지 정보를 모르는 요청이므로 동작 모듈설정 필터를 건너뜀 — 노출 여부는 트리거에서 이미 판단)
     * $isDocument: 게시글(내용글) 보기 화면 여부 — true 이면 '게시글 보기 화면에서는 출력 안 함' 배너를 제외
     * $categoryTitle: 지금 들어온 카테고리 이름(카테고리 목록 또는 그 카테고리의 글) — 배너에 카테고리 이름을 적었다면 이름이 맞을 때만 노출, 카테고리가 없는 화면('')에서는 그대로 노출
     * $preview: 관리자 미리보기 — true 이면 페이지·모듈·회원그룹 조건과 로그인 숨김을 적용하지 않고 노출 기간이 맞는 활성 배너를 모두 반환
     * - 배너에 '노출 모듈'이 직접 입력되어 있으면 해당 모듈 번호에서만 노출 (동작 모듈설정보다 우선)
     * - 비어 있으면 동작 모듈설정(대상 mid)을 따름 (대상 미지정이면 전체 노출)
     */
    function getPopupItemList($moduleSrl = 0, $mid = null, $isDocument = false, $preview = false, $categoryTitle = '')
    {
        $targetMids = $this->getPopupConfig()->target_mids;
        $args = new stdClass();
        $args->is_active = 'Y';
        $output = executeQueryArray('triplepopup.getPopupItemList', $args);
        if (!$output->toBool()) return array();
        $items = $output->data ?: array();

        // 노출 기간 필터: 시작일 이전이거나 종료일이 지난 항목은 제외 (자동 비노출)
        $today  = date('Ymd');
        $filtered = array();

        // 현재 방문자의 회원그룹: 로그인 회원은 소속 그룹(group_srl), 비로그인은 'guest'
        $memberSrl    = \Rhymix\Framework\Session::getMemberSrl();
        $viewerGroups = $memberSrl ? array_map('strval', array_keys(\MemberModel::getMemberGroups($memberSrl))) : array('guest');

        foreach ($items as $item) {
            $start = isset($item->start_date) ? (string)$item->start_date : '';
            $end   = isset($item->end_date)   ? (string)$item->end_date   : '';
            if ($start !== '' && $start > $today) continue; // 아직 시작 전
            if ($end   !== '' && $end   < $today) continue; // 이미 종료됨

            // 회원그룹 필터: 지정이 없으면 전체 노출, 지정하면 해당 그룹 회원(또는 'guest' 선택 시 비로그인)에게만 노출
            $targetGroups = $this->_splitTargetGroups(isset($item->target_groups) ? $item->target_groups : '');
            unset($item->target_groups);
            if (!$preview && !empty($targetGroups) && !array_intersect($targetGroups, $viewerGroups)) continue;

            // 게시글 보기 화면에서는 출력 안 함으로 지정한 배너는 내용글 화면에서 제외 (목록 화면에서만 노출)
            if (!$preview && $isDocument && isset($item->hide_on_document) && $item->hide_on_document === 'Y') continue;
            unset($item->hide_on_document);

            // 노출 모듈 필터: 배너에 직접 입력한 모듈 번호가 있으면 그 모듈에서만, 없으면 동작 모듈설정(대상 mid)을 따른다
            $targetModules = $this->_splitTargetModules(isset($item->target_modules) ? $item->target_modules : '');
            unset($item->target_modules);
            if ($preview) {
                // 미리보기는 페이지 조건 없이 통과
            } elseif (!empty($targetModules)) {
                if (!in_array((string)(int)$moduleSrl, $targetModules, true)) continue;
            } elseif (!empty($targetMids) && $mid !== null && ($mid === '' || !in_array((string)$mid, $targetMids, true))) {
                continue;
            }

            // 카테고리 필터: 배너에 직접 입력한 카테고리 이름이 있으면, 카테고리 안에 들어왔을 때 이름이 맞는 경우에만 노출
            // (전체 목록·홈처럼 카테고리가 정해지지 않은 화면에서는 그대로 노출)
            $targetCategories = array();
            foreach (preg_split('/[,，\r\n]+/u', isset($item->target_categories) ? (string)$item->target_categories : '', -1, PREG_SPLIT_NO_EMPTY) as $name) {
                $targetCategories[] = mb_strtolower(trim($name));
            }
            unset($item->target_categories);
            if (!$preview && !empty($targetCategories) && trim($categoryTitle) !== '' && !in_array(mb_strtolower(trim($categoryTitle)), $targetCategories, true)) continue;

            // 기본 배경이미지 선택 시 해당 이미지 사용 (업로드 이미지보다 우선, 언어별 이미지보다는 후순위)
            if (!empty($item->body_preset)) $item->body_image = $this->getPresetImageUrl($item->body_preset);
            unset($item->body_preset);

            // 언어별 이미지: 현재 접속 언어 이미지가 있으면 교체, 없으면 기본 이미지 사용
            $lang_images = $this->decodeLangImages(isset($item->body_images) ? $item->body_images : '');
            $cur_lang    = Context::getLangType();
            if (isset($lang_images[$cur_lang])) {
                $item->body_image = $lang_images[$cur_lang];
            }
            unset($item->body_images);

            // 유튜브 배너: 영상 ID·쇼츠 여부·재생 옵션을 내려준다 (주소가 올바르지 않으면 이미지 배너로 처리)
            $yt = (isset($item->media_type) && $item->media_type === 'youtube')
                ? $this->parseYoutubeUrl(isset($item->youtube_url) ? $item->youtube_url : '') : null;
            if ($yt) {
                $opt = $this->decodeYoutubeOptions(isset($item->youtube_options) ? $item->youtube_options : '');
                $item->media_type     = 'youtube';
                $item->youtube_id     = $yt->id;
                $item->youtube_shorts = $yt->shorts;
                $item->youtube = array(
                    'autoplay'    => $opt->autoplay === 'Y',
                    'mute'        => $opt->mute === 'Y',
                    'loop'        => $opt->loop === 'Y',
                    'controls'    => $opt->controls === 'Y',
                    'cover'       => $opt->cover === 'Y',
                    'pause_slide' => $opt->pause_slide === 'Y',
                    'start'       => $opt->start,
                    'width'       => $opt->width,
                );
            } else {
                $item->media_type = 'image';
            }
            unset($item->youtube_url, $item->youtube_options);

            // 텍스트 본문 언어별 내용: 현재 접속 언어의 본문이 있으면 교체, 없으면 기본 본문 사용
            $html_contents = json_decode((string)($item->html_contents ?? ''), true);
            if (is_array($html_contents) && !empty($html_contents[$cur_lang])) {
                $item->html_content = $html_contents[$cur_lang];
            }
            unset($item->html_contents);

            // 다국어 코드 → 현재 접속 언어의 텍스트로 치환
            foreach ($this->getLangFields() as $f) {
                if (isset($item->{$f})) $item->{$f} = $this->resolveLangText($item->{$f});
            }
            // 하단 로그인·SNS 로그인: 이미 로그인한 회원에게는 보여주지 않음 (하단 버튼은 그대로 표시)
            if ($memberSrl && !$preview) {
                $item->footer_login = 'N';
                $item->footer_sns   = 'N';
            }
            // SNS 로그인: ZZAN 소셜 로그인 모듈이 설치되어 있지 않으면 출력하지 않음
            if (!$this->isSnsLoginInstalled()) {
                $item->footer_sns = 'N';
            }
            // 게시글 가져오기: 연결된 글이 공개 상태이고 현재 방문자가 열람 가능하면 글 내용으로 본문을 대체 (실시간 반영)
            if (!empty($item->source_document_srl)) {
                $oDocument = \DocumentModel::getDocument((int)$item->source_document_srl, false, false);
                if ($oDocument->isExists() && $oDocument->get('status') === \DocumentModel::getConfigStatus('public') && $oDocument->isAccessible(true)) {
                    // 게시판 화면과 같은 래퍼(rhymix_content xe_content)를 유지해 사이트 CSS 가 그대로 적용되게 한다
                    $raw = $oDocument->getContent(false, true, false, true);
                    // 본문 안의 <style> 은 HTMLFilter 가 글자로 바꿔 버리므로 먼저 떼어 내고, 위험한 구문만 제거한 뒤 앞에 붙인다
                    $css = '';
                    if (preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $raw, $m)) {
                        $css = '<style>' . preg_replace('#@import[^;]*;?|expression\s*\(|javascript\s*:|behavior\s*:|-moz-binding#i', '', implode("\n", $m[1])) . '</style>';
                        $raw = preg_replace(array('#<style\b[^>]*>.*?</style>#is', '#<p[^>]*>\s*</p>#i'), '', $raw);
                    }
                    $item->html_content = $css . \Rhymix\Framework\Filters\HTMLFilter::clean($raw, true, true);
                    $item->html_raw     = 'Y'; // 팝업 기본 글꼴·여백 스타일을 끄고 원문 스타일 그대로 표시
                }
            }
            // 에디터 컴포넌트(<img editor_component=...>)를 실제 출력 HTML 로 변환
            if (!empty($item->html_content)) {
                $item->html_content = getController('editor')->transComponent($item->html_content);
            }
            $filtered[$item->slot_number] = $item;
        }

        // 관리자에서 지정한 표시 순서대로 정렬
        $result = array();
        foreach ($this->getSlotOrder() as $slot_number) {
            if (isset($filtered[$slot_number])) {
                $result[] = $filtered[$slot_number];
            }
        }
        return $result;
    }

    function getPopupItemListAll()
    {
        $output = executeQueryArray('triplepopup.getPopupItemListAll');
        if (!$output->toBool()) return array();
        return $output->data ?: array();
    }

    function getPopupItem($slot_number)
    {
        $args = new stdClass();
        $args->slot_number = (int)$slot_number;
        $output = executeQuery('triplepopup.getPopupItem', $args);
        if (!$output->toBool()) return null;
        return $output->data;
    }

    function getSlotMap()
    {
        $items = $this->getPopupItemListAll();
        $map = array();
        foreach ($items as $item) {
            $map[$item->slot_number] = $item;
        }
        return $map;
    }

    /**
     * 표시 순서대로 정렬된 배너 항목 배열을 반환.
     * 등록되지 않은 항목도 기본값으로 채우고, 노출기간 상태(status)와 표시번호(display_no)를 계산한다.
     */
    function getSlotList()
    {
        $map   = $this->getSlotMap();
        $today  = date('Ymd');
        $byNum = array();

        // 노출 회원그룹 선택지: 비로그인 + 사이트의 회원그룹 전체 (관리자 편집 폼용)
        $groupChoices = array();
        $guest = new stdClass();
        $guest->value = 'guest';
        $guest->title = '비로그인';
        $guest->is_guest = true;
        $groupChoices[] = $guest;
        foreach (\MemberModel::getGroups() as $groupSrl => $group) {
            $choice = new stdClass();
            $choice->value    = (string)$groupSrl;
            $choice->title    = $this->resolveLangText($group->title);
            $choice->is_guest = false;
            $groupChoices[] = $choice;
        }

        // 노출 모듈 번호 → 모듈 이름 (관리자 입력란 안내용)
        $moduleNames = array();
        foreach ((array)getModel('module')->getMidList() as $mid => $info) {
            $title = trim($this->resolveLangText(isset($info->browser_title) ? $info->browser_title : ''));
            if ($title === '' || strpos($title, '$user_lang->') === 0) $title = $mid;
            $moduleNames[(int)$info->module_srl] = $title . ' (' . $mid . ')';
        }

        for ($i = 1; $i <= 6; $i++) {
            if (isset($map[$i]) && $map[$i]) {
                $slot = $map[$i];
                $slot->exists = true;
            } else {
                $slot = new stdClass();
                $slot->slot_number     = $i;
                $slot->badge_text      = '';
                $slot->badge_bg_color  = '#0071e3';
                $slot->badge_text_color = '#ffffff';
                $slot->body_image      = '';
                $slot->body_images     = '';
                $slot->media_type      = 'image';
                $slot->youtube_url     = '';
                $slot->youtube_options = '';
                $slot->title_text      = '';
                $slot->sub_text        = '';
                $slot->html_content    = '';
                $slot->html_contents   = '';
                $slot->html_position   = 'top';
                $slot->html_bg_color   = '#ffffff';
                $slot->html_bg_trans   = 0;
                $slot->card_shadow     = 'N';
                $slot->overlay_dim     = 42;
                $slot->body_preset     = 0;
                $slot->source_document_srl = '';
                $slot->target_groups   = '';
                $slot->target_modules  = '';
            $slot->target_categories = '';
                $slot->hide_on_document = 'N';
                $slot->hide_buttons    = 'N';
                $slot->click_url       = '';
                $slot->click_target    = 'blank';
                $slot->footer_text     = '';
                $slot->footer_bg_color = '#0071e3';
                $slot->footer_text_color = '#ffffff';
                $slot->footer_login    = 'N';
                $slot->footer_sns      = 'N';
                $slot->start_date      = '';
                $slot->end_date        = '';
                $slot->is_active       = 'Y';
                $slot->exists          = false;
            }

            $start = isset($slot->start_date) ? (string)$slot->start_date : '';
            $end   = isset($slot->end_date)   ? (string)$slot->end_date   : '';

            // 배너 종류(이미지/유튜브)와 유튜브 재생 옵션 (관리자 편집 폼용)
            $slot->media_type  = (isset($slot->media_type) && $slot->media_type === 'youtube') ? 'youtube' : 'image';
            $slot->youtube_url = isset($slot->youtube_url) ? (string)$slot->youtube_url : '';
            $ytOpt = $this->decodeYoutubeOptions(isset($slot->youtube_options) ? $slot->youtube_options : '');
            foreach ($this->getYoutubeOptionDefaults() as $key => $default) {
                $slot->{'yt_' . $key} = $ytOpt->{$key};
            }
            $slot->yt_start = $ytOpt->start;
            $slot->yt_width = ($ytOpt->width > 0) ? $ytOpt->width : '';

            // 색상 기본값 보강 (마이그레이션 이전 행 대비)
            if (!isset($slot->badge_text_color)  || $slot->badge_text_color  === '') $slot->badge_text_color  = '#ffffff';
            if (!isset($slot->footer_text_color) || $slot->footer_text_color === '') $slot->footer_text_color = '#ffffff';
            $slot->footer_login = (isset($slot->footer_login) && $slot->footer_login === 'Y') ? 'Y' : 'N';
            $slot->hide_on_document = (isset($slot->hide_on_document) && $slot->hide_on_document === 'Y') ? 'Y' : 'N';
            $slot->hide_buttons = (isset($slot->hide_buttons) && $slot->hide_buttons === 'Y') ? 'Y' : 'N';
            $slot->footer_sns   = (isset($slot->footer_sns) && $slot->footer_sns === 'Y') ? 'Y' : 'N';
            if (!isset($slot->click_target) || $slot->click_target === '') $slot->click_target = 'blank';
            if (!isset($slot->html_content)) $slot->html_content = '';
            if (!isset($slot->html_position) || $slot->html_position !== 'overlay') $slot->html_position = 'top';
            if (!isset($slot->html_bg_color) || $slot->html_bg_color === '') $slot->html_bg_color = '#ffffff';
            $slot->html_bg_trans = isset($slot->html_bg_trans) ? max(0, min(100, (int)$slot->html_bg_trans)) : 0;
            // 배너 테두리 (굵기 0 = 없음, 색상 기본 #ffaa56)
            $slot->border_width = isset($slot->border_width) ? max(0, min(20, (int)$slot->border_width)) : 0;
            // 배너별 자동 종료 시간 (초): 빈칸 = 전체 설정 따름, 0 = 자동 종료 안 함
            $slot->auto_close_sec = (isset($slot->auto_close_sec) && ctype_digit((string)$slot->auto_close_sec)) ? (string)min(3600, (int)$slot->auto_close_sec) : '';
            if (!isset($slot->border_color) || $slot->border_color === '') $slot->border_color = '#ffaa56';
            // 배너 그림자 (기본 N = 숨김, Y = 표시)
            $slot->card_shadow = (isset($slot->card_shadow) && $slot->card_shadow === 'Y') ? 'Y' : 'N';
            // 배경 어둡기 (0~100%, 기본 42 = 기존 투명도). 0 도 유효한 값이라 empty() 를 쓰지 않는다
            $slot->overlay_dim = (isset($slot->overlay_dim) && $slot->overlay_dim !== '') ? max(0, min(100, (int)$slot->overlay_dim)) : 42;

            // 기본 배경이미지 목록·선택값 (관리자용)
            $slot->body_preset = isset($slot->body_preset) ? max(0, min(6, (int)$slot->body_preset)) : 0;
            $slot->presets     = array();
            for ($pn = 1; $pn <= 6; $pn++) {
                $pr = new stdClass();
                $pr->no  = $pn;
                $pr->url = $this->getPresetImageUrl($pn);
                $slot->presets[] = $pr;
            }
            $slot->preview_image = $slot->body_preset ? $slot->presets[$slot->body_preset - 1]->url : $slot->body_image;

            // 게시글 가져오기: 연결된 글 번호·제목 (관리자 표시용)
            if (empty($slot->source_document_srl)) $slot->source_document_srl = '';
            $slot->source_document_title = $slot->source_document_srl ? \DocumentModel::getDocument((int)$slot->source_document_srl, false, false)->getTitleText() : '';

            // 노출 회원그룹: 선택지에 현재 선택 여부를 표시 (미선택 = 전체 노출)
            $pickedGroups = $this->_splitTargetGroups(isset($slot->target_groups) ? $slot->target_groups : '');
            $slot->groups = array();
            foreach ($groupChoices as $choice) {
                $row = clone $choice;
                $row->checked = in_array($row->value, $pickedGroups, true);
                $slot->groups[] = $row;
            }

            // 노출 모듈(직접 입력한 모듈 번호): 입력란 표시값과 번호별 모듈 이름 (비어 있으면 동작 모듈설정을 따름)
            $pickedModules = $this->_splitTargetModules(isset($slot->target_modules) ? $slot->target_modules : '');
            $slot->target_modules = implode(', ', $pickedModules);
            $slot->target_module_names = array();
            foreach ($pickedModules as $srl) {
                $slot->target_module_names[] = $srl . ' ' . (isset($moduleNames[(int)$srl]) ? $moduleNames[(int)$srl] : '(없는 모듈)');
            }
            $slot->target_module_names = implode(' · ', $slot->target_module_names);

            // 언어별 이미지 목록 (관리자 탭용)
            $lang_images = $this->decodeLangImages(isset($slot->body_images) ? $slot->body_images : '');
            $slot->lang_images = array();
            foreach ($this->getEnabledLangs() as $code => $name) {
                $li = new stdClass();
                $li->code  = $code;
                $li->name  = $name;
                $li->image = isset($lang_images[$code]) ? $lang_images[$code] : '';
                $slot->lang_images[] = $li;
            }

            // 텍스트 본문 언어별 탭용 JSON (_default = 기본 본문)
            $html_contents = json_decode((string)($slot->html_contents ?? ''), true);
            $slot->html_contents_json = json_encode(array_merge(is_array($html_contents) ? $html_contents : array(), array('_default' => (string)$slot->html_content)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            // 관리자 미리보기용 표시 텍스트 (다국어 코드 치환값)
            foreach ($this->getLangFields() as $f) {
                $slot->{$f . '_display'} = $this->resolveLangText(isset($slot->{$f}) ? $slot->{$f} : '');
            }

            $slot->start_date_input = $this->_toDateInput($start);
            $slot->end_date_input   = $this->_toDateInput($end);
            $slot->period_label     = $this->_periodLabel($start, $end);

            if (!$slot->exists) {
                $slot->status = 'none';
            } elseif ($slot->is_active !== 'Y') {
                $slot->status = 'inactive';
            } elseif ($end !== '' && $end < $today) {
                $slot->status = 'expired';
            } elseif ($start !== '' && $start > $today) {
                $slot->status = 'pending';
            } else {
                $slot->status = 'active';
            }

            $byNum[$i] = $slot;
        }

        // 표시 순서대로 재배열 + 표시번호 부여
        $list = array();
        $pos  = 1;
        foreach ($this->getSlotOrder() as $slot_number) {
            if (!isset($byNum[$slot_number])) continue;
            $slot = $byNum[$slot_number];
            $slot->display_no = $pos++;
            $list[] = $slot;
        }
        return $list;
    }

    /** 'guest,3,5' 형태의 저장값 → 배열 (빈 값이면 빈 배열 = 전체 노출) */
    function _splitTargetGroups($value)
    {
        return array_values(array_filter(explode(',', (string)$value), 'strlen'));
    }

    /** '457996,457997' 형태의 저장값 → 모듈 번호 배열 (빈 값이면 빈 배열 = 동작 모듈설정을 따름) */
    function _splitTargetModules($value)
    {
        return array_values(array_filter(array_map('trim', explode(',', (string)$value)), 'ctype_digit'));
    }

    function _toDateInput($ymd)
    {
        if (strlen($ymd) !== 8) return '';
        return substr($ymd, 0, 4) . '-' . substr($ymd, 4, 2) . '-' . substr($ymd, 6, 2);
    }

    function _fmtDot($ymd)
    {
        if (strlen($ymd) !== 8) return '';
        return substr($ymd, 2, 2) . '.' . substr($ymd, 4, 2) . '.' . substr($ymd, 6, 2);
    }

    function _periodLabel($start, $end)
    {
        $s = $this->_fmtDot($start);
        $e = $this->_fmtDot($end);
        if ($s === '' && $e === '') return '상시';
        if ($s !== '' && $e !== '') return $s . ' ~ ' . $e;
        if ($s !== '') return $s . ' ~';
        return '~ ' . $e;
    }
}
