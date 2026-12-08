/* QSL Desk 使用指南内容。修改时请同步 docs/GUIDE.md。 */
(function () {
  'use strict';
  window.QSL_GUIDE_HTML = `
  <div class="guide-hero" id="guide-top">
    <div class="guide-kicker">保姆级操作手册</div>
    <h2>从第一次登录到回卡完成</h2>
    <p>按真实操作顺序拆成十二个章节，每个章节再分为可折叠的小节。说明点哪里、填什么、保存后发生什么，以及出错时先检查什么。</p>
    <div class="guide-actions">
      <a class="btn btn-primary" href="#/out/new">新建发卡</a>
      <a class="btn" href="#/in">扫码收卡</a>
      <a class="btn" href="#/settings">个人设置</a>
    </div>
  </div>
  <div class="guide-toc">
    <div class="guide-toc-group">入门与发卡</div>
    <button type="button" class="guide-toc-item" data-guide-section="send"><span>01</span>第一次使用与账户</button>
    <button type="button" class="guide-toc-item" data-guide-section="new"><span>02</span>发卡基础</button>
    <button type="button" class="guide-toc-item" data-guide-section="multi"><span>03</span>多 QSO 与邮寄载体</button>
    <div class="guide-toc-group">打印与收卡</div>
    <button type="button" class="guide-toc-item" data-guide-section="print"><span>04</span>打印与标签</button>
    <button type="button" class="guide-toc-item" data-guide-section="envelope"><span>05</span>信封与交寄</button>
    <button type="button" class="guide-toc-item" data-guide-section="receive"><span>06</span>收卡、退信与超期</button>
    <div class="guide-toc-group">申请与审核</div>
    <button type="button" class="guide-toc-item" data-guide-section="apply"><span>07</span>自助申请</button>
    <button type="button" class="guide-toc-item" data-guide-section="review"><span>08</span>申请审核与明信片</button>
    <div class="guide-toc-group">卡片与内容</div>
    <button type="button" class="guide-toc-item" data-guide-section="cards"><span>09</span>卡面与模板</button>
    <button type="button" class="guide-toc-item" data-guide-section="content"><span>10</span>字体、RMKS 与库存</button>
    <div class="guide-toc-group">系统与支持</div>
    <button type="button" class="guide-toc-item" data-guide-section="sync"><span>11</span>Wavelog、邮资、通知与一言</button>
    <button type="button" class="guide-toc-item" data-guide-section="system"><span>12</span>账户、权限、界面与 FAQ</button>
  </div>

  <section class="panel guide-section" id="guide-send">
    <div class="panel-head"><h2>01 · 第一次使用与账户</h2><span class="muted">登录、本台信息、Wavelog 和地址簿</span></div>
    <div class="panel-body">
      <h3 class="guide-subhead">1.1 登录与账户角色</h3>
<ol class="guide-steps">
        <li>打开站点首页，输入登录呼号、账户别名或密码。安装器创建的第一个管理员以呼号登录；之后可在「账号与安全」中设置别名，使用别名而不必输入呼号。</li>
        <li>登录后左侧是主要功能：总览、发卡记录、收卡登记、地址簿、申请审核、交寄批次、打印队列、EyeBall 卡、个人设置；管理员额外看到系统设置。</li>
        <li>账户分三种：管理员可管理全局设置和账户；操作员可管理自己的发卡、地址、模板和打印；只读账户只能查看，不能保存任何修改。</li>
        <li>如果页面提示「只读账户不能操作」，请让管理员在系统设置 → 账户中调整角色或权限组。</li>
      </ol>
      <h3 class="guide-subhead">1.2 先填写本台信息</h3>
<ol class="guide-steps">
        <li>打开「个人设置 → 本台与回邮」。</li>
        <li>填写本台呼号、姓名、回邮地址、国家、邮编和网格。回邮地址按行填写，可使用中文。</li>
        <li>这些字段会出现在 RETURN 标签、回邮信封和明信片背面，不是登录账号信息。</li>
        <li>保存后建议打印一张测试标签，确认地址没有换行错误或超出标签范围。</li>
      </ol>
      <h3 class="guide-subhead">1.3 配置 Wavelog</h3>
<ol class="guide-steps">
        <li>在 Wavelog 中创建 API v2 Token，至少勾选 <code>qso:read</code>、<code>lookup:read</code>、<code>station:read</code>；需要回写 QSL 状态时再勾选 <code>qso:write</code>。</li>
        <li>打开「个人设置 → Wavelog 接口」，填写 Wavelog 地址和 Token，保存后点「测试连接」。</li>
        <li>本站与 Wavelog 在同一台机器时，优先填内网地址，例如 <code>http://127.0.0.1/wavelog</code>，不要使用外网端口。</li>
        <li>连接失败时依次检查：地址是否带 <code>http://</code> 或 <code>https://</code>、Token 是否过期、权限是否勾选、服务器是否能访问该地址。</li>
      </ol>
      <h3 class="guide-subhead">1.4 建立地址簿</h3>
<ol class="guide-steps">
        <li>打开「地址簿」，点「＋ 新增地址」，填写呼号、姓名、地址行、国家和邮编。</li>
        <li>国内挂号必须填写手机号；手机号会印在 TO 标签的地址中。</li>
        <li>同一呼号可以保存多条地址，系统优先使用有效且最近核实的地址。</li>
        <li>也可以点「CSV 导入」批量导入；第一行必须是表头，至少包含 <code>callsign</code>。</li>
        <li>退信时系统会把对应地址标记为无效；修正后重新保存即可恢复为有效地址。</li>
      </ol>
    </div>
  </section>
  <section class="panel guide-section" id="guide-new">
    <div class="panel-head"><h2>02 · 发卡基础</h2><span class="muted">QSO、地址、邮资和确认发卡</span></div>
    <div class="panel-body">
      <h3 class="guide-subhead">2.1 新建一张发卡</h3>
<ol class="guide-steps">
        <li>打开「发卡记录 → 新建发卡」。</li>
        <li>在呼号框输入对方呼号，可只输入一部分；也可以加波段或模式缩小范围。留空会显示最近 QSO。</li>
        <li>在结果中勾选一条 QSO。如果这个 QSO 已有活动发卡，系统会拒绝重复创建；退信或取消后才能重发。</li>
        <li>点「下一步」进入地址步骤。地址簿中有有效地址时直接选择；没有则填写新地址，至少填写地址行 1 或国家。</li>
        <li>国家决定国内/国际。中国为国内，其他国家为国际；系统会自动选择，也可以手动改。</li>
        <li>国际邮件再选择航空或水陆路；所有邮件选择平信或挂号。国内没有航空/水陆路选项。</li>
        <li>卡局方式选择 BURO 时，系统按 BURO 期限计算应回日期。</li>
        <li>需要回执时勾选「附回执」，填写重量，等邮资估算完成后可手动修正金额。</li>
        <li>在同一个页面完成打印选择：TO/FROM/RETURN 标签、QSL 卡、信封、信封规格和 SASE。确认发卡即生成对应打印任务。</li>
        <li>信封/标签与 QSL 卡是不同输出，可以同时选择；确认发卡后分别生成信封或标签任务、QSL 卡任务。</li>
        <li>地址行的州/省、地址行 4 和 QSL via 收在「补充地址与路由」折叠区，减少页面长度。</li>
        <li>点「确认发卡并生成打印任务」。系统生成发卡记录、回邮短码和所选打印任务。</li>
        <li>创建完成可以直接「打开打印页」，也可以先关闭，之后在发卡详情补打。</li>
      </ol>
      <div class="guide-note"><strong>打印内容怎么选</strong><br>TO 贴去程信封；FROM 贴寄件人位置；RETURN 贴在你附给对方的 SAE 上。RETURN 标签不是贴在去程信封上的。</div>
      <h3 class="guide-subhead">2.2 物流编码、二维码与时间</h3>
<ol class="guide-steps">
        <li>RETURN 二维码用于扫码定位本站发卡；物流编码用于挂号、回执和邮局查询。两者不能互相替代。</li>
        <li>发卡时不需要填写物流编码；到邮局交寄后，在「交寄批次 → 交寄登记」统一填写。</li>
        <li>卫星 QSO 使用普通频率字段，打印时自动显示上下行两行；也可在模板中添加卫星名称。</li>
        <li>台址网格和 PSE/TNX 可在模板字段库中按需添加。</li>
        <li>系统内部保存 UTC；模板可同时放置 UTC、BJT 或拆分年月日。</li>
      </ol>
      <h3 class="guide-subhead">2.3 选择地址与补充字段</h3>
<ol class="guide-steps">
        <li>地址簿有该呼号的有效地址时，优先从下拉框选择；字段会自动填入并锁定。</li>
        <li>没有有效地址时，填写姓名、国家、地址行 1 和地址行 2；国内挂号必须填写手机号。</li>
        <li>州/省、地址行 4 和 QSL via 收在「补充地址与路由」折叠区，需要时展开填写。</li>
        <li>地址与 QSO 呼号不一致时，系统会拒绝发卡。</li>
        <li>保存新地址后，下一次发卡会出现在地址簿中。</li>
      </ol>
      <h3 class="guide-subhead">2.4 重量、邮资与回执</h3>
<ol class="guide-steps">
        <li>填写重量后，系统按国内/国际、平信/挂号、航空/水陆路估算邮资。</li>
        <li>「附回执」只对挂号邮件有效；普通平信无法附加回执。</li>
        <li>估算金额自动填入实际成本，可根据实际邮资手动修改。</li>
        <li>邮资规则由管理员在全局设置中维护；个人不能修改规则。</li>
        <li>确认发卡后仍可在详情中修改物流编码和备注，但邮资不会自动重算。</li>
      </ol>
    </div>
  </section>
  <section class="panel guide-section" id="guide-multi">
    <div class="panel-head"><h2>03 · 多 QSO 与邮寄载体</h2><span class="muted">多卡同信封、多 QSO 同卡、标签和信封</span></div>
    <div class="panel-body">
      <h3 class="guide-subhead">3.1 同信封与多 QSO 卡</h3>
<ol class="guide-steps">
        <li>同一呼号有多条 QSO 时，可以在选择 QSO 的步骤一次勾选多条。</li>
        <li>多 QSO 时选择「多卡同信封」或「多 QSO 同卡」：前者生成 N 张卡共用信封，后者只生成 1 张卡。</li>
        <li>多 QSO 同卡最多 20 条，必须属于同一收件呼号；模板需开启多 QSO 卡并设置足够数量。</li>
        <li>QSL 模板会按模式和 QSO 数量自动匹配；没有匹配模板时会在打印选择处提示。</li>
        <li>信封/标签与 QSL 卡可以同时生成；多 QSO 同卡仍只生成 1 张卡，邮寄载体按信封或标签各生成一个任务。</li>
        <li>合并后库存、邮资和发卡状态都按一张实体卡计算；标记已发或回卡时同步卡下全部 QSO。</li>
        <li>选择「多卡同信封」时保持每个 QSO 一张卡，共用一套标签和信封；选择「多 QSO 同卡」时只生成一张卡。</li>
        <li>不同呼号请分别建卡；只是同一个 Manager 地址时，用同一物流编码分组即可。</li>
        
      </ol>
      <h3 class="guide-subhead">3.2 多 QSO 同卡仍然需要邮寄载体</h3>
<ol class="guide-steps">
        <li>「多 QSO 同卡」只决定卡片本身是一张还是多张，不会自动取消邮寄载体。</li>
        <li>标签模式下仍可勾选 TO、FROM、RETURN 标签；多 QSO 同卡只生成一套标签。</li>
        <li>信封模式下仍会生成信封任务；需要回邮信封时同时勾选 SASE。</li>
        <li>QSL 卡与信封/标签是两类不同输出，可以同时生成；不会重复生成同一张卡。</li>
        <li>发卡结果区会分别显示「打开打印页」「打开 QSL 卡打印页」「打开信封打印页」入口。</li>
      </ol>
      <h3 class="guide-subhead">3.3 多 QSO 模板数量与自动匹配</h3>
<ol class="guide-steps">
        <li>模板顶部开启「多 QSO 卡」并填写单卡 QSO 数量，数量必须不小于本次选择的 QSO 数。</li>
        <li>发卡页选择「多 QSO 同卡」后，QSL 模板下拉框只显示数量足够的模板。</li>
        <li>系统会优先自动选择第一个匹配模板；没有匹配模板时会在下方提示。</li>
        <li>模板字段副本按 QSO 序号绑定，拖出两个呼号会自动生成 QSO 1、QSO 2 两个占位。</li>
        <li>打印时卡片 QSO 数超过模板数量会被拒绝，并提示增加模板 QSO 数量。</li>
        <li>模板数量大于实际 QSO 数时，打印会自动在下一个 QSO 位置输出「————（以下空白）————」，位置随实际 QSO 条数变化。</li>
      </ol>
    </div>
  </section>
  <section class="panel guide-section" id="guide-print">
    <div class="panel-head"><h2>04 · 打印与标签</h2><span class="muted">打印设置、标签队列和校准</span></div>
    <div class="panel-body">
      <h3 class="guide-subhead">4.1 选择打印方式</h3>
<ol class="guide-steps">
        <li>打开「个人设置 → 打印设置」。</li>
        <li>选择「标签纸打印」或「信封直接打印」。两者只启用一种。</li>
        <li>标签模式可以建立多套标签规格并设置默认；打印时选择规格。</li>
        <li>信封模式内置 DL、ZL、C5、C4，可调整尺寸、边距、字号和微调，支持喷墨、激光和针式打印机。</li>
        <li>QSL、EyeBall、标签和信封偏移分别保存。偏移只影响实际打印，不改变页面预览。</li>
        <li>「清空自定义规格」会同时清除标签和信封参数，恢复内置默认。</li>
      </ol>
      <h3 class="guide-subhead">4.2 打印标签</h3>
<ol class="guide-steps">
        <li>打开「打印队列」，找到待打印任务，点「打开打印页」。</li>
        <li>打印机驱动选择与实际标签一致的纸张，例如 75 × 50 mm。</li>
        <li>浏览器缩放设为 100%，页边距设为无，不要选择「适合页面」。</li>
        <li>打印完成后回到打印队列，点「标记已打印」，发卡状态变为已打印。</li>
        <li>如果四角超出页面，先检查驱动纸张、缩放和页边距，再调整对应偏移。</li>
        <li>未打印的任务可以取消；已确认打印的任务不能取消。打印任务保存地址快照，之后修改地址需要重新补打。</li>
        <li>打印队列顶部「显示已打印」是一个开关，点击后切换显示或隐藏已打印任务。</li>
        <li>在搜索框输入呼号、QSO 呼号或任务编号后，搜索结果会自动包含已打印任务，不受开关限制；清空搜索后恢复开关状态。</li>
      </ol>
      <div class="guide-note"><strong>三种标签的作用</strong><br>TO：收件人地址，贴去程信封。FROM：本台地址，贴寄件人位置。RETURN：本台地址和二维码，贴在附给对方的 SAE 上。</div>
    </div>
  </section>
  <section class="panel guide-section" id="guide-envelope">
    <div class="panel-head"><h2>05 · 信封与交寄</h2><span class="muted">信封、SASE、批次和交寄登记</span></div>
    <div class="panel-body">
      <h3 class="guide-subhead">5.1 信封直接打印</h3>
<ol class="guide-steps">
        <li>在打印设置中选择「信封直接打印」。</li>
        <li>选择信封规格，必要时调整边距、字号和旋转。</li>
        <li>新建发卡时默认生成一个信封任务；同一信封的多张卡只生成一封。</li>
        <li>发卡页面可直接选择信封规格和 SASE；确认发卡即生成含寄出信封与回邮信封的任务。</li>
        <li>回邮信封以本台地址为收件人，寄件人栏留空。</li>
        <li>批量打印上限为 200 张；同一批次的多 QSO 只生成一封。</li>
      </ol>
      <h3 class="guide-subhead">5.2 交寄批次</h3>
<ol class="guide-steps">
        <li>打开「交寄批次」，新建批次。</li>
        <li>只能勾选已打印、已经贴好或封好的卡；草稿和已寄出的卡不会出现。</li>
        <li>生成批次后打开汇总单，打印 A4 汇总单。</li>
        <li>到邮局交寄后，回到「交寄登记」，填写每个信封的物流编码。</li>
        <li>点「登记并确认寄出」，系统同时确认寄出并回写 Wavelog 的 QSL sent 状态。</li>
        <li>汇总单包含件数、卡片数、挂号/回执、邮资合计、国家/地区和逐卡明细。</li>
      </ol>
    </div>
  </section>
  <section class="panel guide-section" id="guide-receive">
    <div class="panel-head"><h2>06 · 收卡、退信与超期</h2><span class="muted">扫码、手动收卡、退信和超期</span></div>
    <div class="panel-body">
      <h3 class="guide-subhead">6.1 收卡登记</h3>
<ol class="guide-steps">
        <li>打开「收卡登记」，先选择「扫码收卡」或「手动收卡」。</li>
        <li>扫码收卡：扫描 RETURN 二维码，系统定位发卡并显示卡信息。</li>
        <li>手动收卡：输入呼号、物流编码或 QSO，找到对应发卡。</li>
        <li>确认回卡后，卡状态变为已回，并按设置回写 Wavelog 的 QSL received 状态。</li>
        <li>如果扫错或误登记，可在收卡记录中删除并回退状态。</li>
      </ol>
      <h3 class="guide-subhead">6.2 退信与超期</h3>
<ol class="guide-steps">
        <li>收到退信时，在发卡详情选择「登记退信」，填写原因。</li>
        <li>系统把卡标记为退回，并把对应地址设为无效。</li>
        <li>修正地址后，用同一 QSO 重新新建发卡即可。</li>
        <li>「超期」按 Direct 60 天、BURO 180 天计算，可在设置中调整。</li>
        <li>超期只表示超过预计回卡期限，不代表丢件；可先通过邮件或 BURO 查询。</li>
      </ol>
    </div>
  </section>
  <section class="panel guide-section" id="guide-apply">
    <div class="panel-head"><h2>07 · 自助申请</h2><span class="muted">公开入口、QSL、EyeBall 和明信片</span></div>
    <div class="panel-body">
      <h3 class="guide-subhead">7.1 准备公开入口</h3>
<ol class="guide-steps">
        <li>打开「个人设置 → 公开申请 → 入口与开关」。</li>
        <li>复制总入口 <code>apply.php?u=你的呼号</code> 发给申请人；申请人从这里选择 QSL、EyeBall 或明信片。</li>
        <li>分别打开或关闭 QSL、EyeBall、明信片。关闭后对应公开页立即不可用，已提交的申请仍可在审核页处理。</li>
        <li>在「申请公告」填写每个类别的说明，例如受理范围、寄送方式、预计处理时间。</li>
        <li>公开页默认暗色，右上角可切换明亮/暗色；选择保存在申请人浏览器。</li>
      </ol>
      <h3 class="guide-subhead">7.2 QSL 自助申请</h3>
<ol class="guide-steps">
        <li>申请人打开 QSL 链接，输入自己的呼号。</li>
        <li>系统只显示与你的日志匹配、未发卡且没有待审核申请的 QSO。</li>
        <li>申请人勾选 QSO，选择卡面，填写收件地址后提交。</li>
        <li>库存为 0 的卡面不会出现在公开页。</li>
        <li>提交后显示申请编号；申请人可在「申请进度」用呼号、姓名/ID 或邮箱查询。</li>
      </ol>
      <h3 class="guide-subhead">7.3 EyeBall 申请</h3>
<ol class="guide-steps">
        <li>申请人打开 EyeBall 链接，填写呼号、见面地点、日期、时间和模式。</li>
        <li>EyeBall 不要求匹配日志，也不需要已有 QSO。</li>
        <li>选择卡面并填写地址后提交。</li>
        <li>审核通过后创建 EyeBall 卡并进入打印队列，不写入 Wavelog。</li>
      </ol>
      <h3 class="guide-subhead">7.4 明信片申请</h3>
<ol class="guide-steps">
        <li>申请人打开明信片链接，填写申请人称呼、姓名（可选）和留言。</li>
        <li>留言最多 300 字；启用一言时可点「换一换」，接口慢时会使用本地备用句子。</li>
        <li>点「下一步」选择明信片卡面。卡面显示正面和用户上传的背面，库存为 0 时不可选。</li>
        <li>填写地址行 1、国家，可补充地址行 2、地区、邮编、邮箱和备注。</li>
        <li>提交后等待人工审核；审核通过后生成明信片打印任务。</li>
        <li>你可以在申请详情中点「预览明信片正反面」，查看实际留言、地址和卡背。</li>
      </ol>
    </div>
  </section>
  <section class="panel guide-section" id="guide-review">
    <div class="panel-head"><h2>08 · 申请审核与明信片</h2><span class="muted">审核、库存扣减和正反面预览</span></div>
    <div class="panel-body">
      <h3 class="guide-subhead">8.1 审核申请</h3>
<ol class="guide-steps">
        <li>打开「申请审核」，默认显示待审核。</li>
        <li>用搜索框按呼号、ID 或邮箱查找；用状态筛选切换待审核、已通过、已拒绝。</li>
        <li>点击条目查看详情。QSO 条目可点开查看 Wavelog 实时字段；QSL 卡预览在独立弹窗打开。</li>
        <li>点「通过」会创建发卡或 EyeBall 卡、按申请数量扣减库存，并进入打印队列。</li>
        <li>申请填写的地址会以「已核实」状态自动写入地址簿；明信片申请人不是有效呼号时，无法按呼号归档，只用于本次打印。</li>
        <li>点「拒绝」填写原因；未通过且无关联发卡/打印记录的申请可以删除。</li>
        <li>所有申请必须人工审核，不会自动发卡。</li>
      </ol>
      <h3 class="guide-subhead">8.2 明信片审核与预览</h3>
<ol class="guide-steps">
        <li>明信片审核通过后生成正面和背面两页打印任务。</li>
        <li>申请详情中的「预览明信片正反面」使用实际留言、地址和卡背。</li>
        <li>明信片不要求业余无线电呼号；审核时重点检查收件地址和留言长度。</li>
        <li>拒绝申请时填写原因；已关联发卡或打印任务的申请不能直接删除。</li>
      </ol>
    </div>
  </section>
  <section class="panel guide-section" id="guide-cards">
    <div class="panel-head"><h2>09 · 卡面与模板</h2><span class="muted">正反面、模板编辑、多 QSO 排版</span></div>
    <div class="panel-body">
      <h3 class="guide-subhead">9.1 先分清卡面和卡背</h3>
<ol class="guide-steps">
        <li>QSL/EyeBall 模板只处理卡背：卡背图片、字段、组件和字体。</li>
        <li>卡面图片属于公开卡面库，由申请页展示；模板编辑器不设置卡面。</li>
        <li>公开 QSL/EyeBall 页只展示卡面，不展示模板卡背。</li>
        <li>明信片正面是卡面图片，背面是用户上传的卡背图片；留言、地址、邮编、国家和邮票框叠加在背面。</li>
        <li>未上传卡背的模板标记为「未配置」，不能作为已配置模板使用。</li>
      </ol>
      <h3 class="guide-subhead">9.2 建立或修改 QSL / EyeBall 模板</h3>
<ol class="guide-steps">
        <li>打开「个人设置 → 卡片模板」，找到 QSL 或 EyeBall 区域。</li>
        <li>点「新建模板」或已有模板的「编辑」。</li>
        <li>填写模板名称和卡片实际宽高，单位毫米。</li>
        <li>点「上传卡背图片」，选择 JPG、PNG 或 WebP；图片只用于定位，不会直接作为打印底图输出。</li>
        <li>从右侧字段库展开分类，把需要的字段拖到卡背上。</li>
        <li>可添加对钩、横线、删除线、黑色方块和自定义文字。</li>
        <li>选中字段或组件后按 Delete 删除；Ctrl+Z 撤销，Ctrl+Y 重做，Ctrl+C/V 复制粘贴。</li>
        <li>黑色方块默认 10 × 10 mm，边长在右侧「边长 mm」修改。</li>
        <li>需要模板字体时，在字体下拉框选择管理员已上传的字体。</li>
        <li>点「保存」；保存后待打印任务会自动同步最新版式。</li>
      </ol>
      <div class="guide-note"><strong>字段没有出现在打印结果</strong><br>先确认字段已经拖到画布内、没有超出卡片边界，再检查打印偏移。卡背图片本身不会打印，只用于定位。</div>
            <h3 class="guide-subhead">9.3 明信片文字模板</h3>
      <ol class="guide-steps">
        <li>明信片不再借用 QSL 卡背模板，使用独立的「明信片文字模板」。</li>
        <li>打开「个人设置 → 卡片模板 → 明信片文字模板 → 编辑文字模板」。</li>
        <li>在顶部选择一张已上传卡背的明信片卡面，卡背图片会作为编辑器背景，方便对齐文字。</li>
        <li>选择横版或竖版；横版默认 150 × 100 mm，竖版默认 100 × 150 mm，保存时自动整理宽高。</li>
        <li>从字段库添加留言、姓名、地址行、邮政编码、国家、本台信息、邮票框、文字或横线。</li>
        <li>拖动字段调整位置；右侧可设置字号、宽度、高度、对齐和字间距。</li>
        <li>邮政编码的字间距单独可调，用于匹配卡背上的方框或数字间距。</li>
        <li>文字模板只控制文字层，不修改卡背图片和卡面设计；保存后应用到该账户所有明信片。</li>
      </ol>
      <h3 class="guide-subhead">9.4 多 QSO 模板</h3>
      <ol class="guide-steps">
        <li>在 QSL 模板顶部勾选「多 QSO 卡」，填写单卡 QSO 数量（2–6）。</li>
        <li>选择占位方向和间距：竖向适合 QSO 逐行排列，横向适合并排；间距按卡片宽度/高度百分比计算。</li>
        <li>从字段库点或拖出字段时，会一次生成与 QSO 数量相同的占位，自动绑定 QSO 1…N，并显示序号。</li>
        <li>同一呼号的多条 QSO 共用一张卡；时间、频率、模式、信号报告等字段分别放在各 QSO 占位内。</li>
        <li>字段右侧的 QSO 下拉框可单独修改某一条占位绑定的 QSO 序号。</li>
        <li>顶部「拖动方式」默认整列：拖动任意一个字段副本会带动同字段的 QSO 1…N 一起移动并对齐；选择整行可带动同一 QSO 的所有字段；按住 Alt 只拖一个。</li>
        <li>模板数量大于实际 QSO 数时，打印会自动在下一个 QSO 位置输出「————（以下空白）————」；空白线宽度可在模板顶部修改。</li>
        <li>模板顶部的「预览 QSO 数」用于在编辑器里查看空白标记位置；设为实际 QSO 数即可预览标记。</li>
        <li>字段位置按百分比精确摆放；打印时按卡片实际 QSO 顺序取值。</li>
        <li>卡片 QSO 数量不能超过模板设置的数量，否则打印会提示「模板单卡 QSO 数量不足」。</li>
        <li>卫星 QSO 可添加「↑/↓ 频率（同行）」字段，把上下行频率显示在同一行；需要分行时使用「↑/↓ 频率（分行）」。</li>
      </ol>
    </div>
  </section>
  <section class="panel guide-section" id="guide-content">
    <div class="panel-head"><h2>10 · 字体、RMKS 与库存</h2><span class="muted">公开卡面、字体、祝福语和补货</span></div>
    <div class="panel-body">
      <h3 class="guide-subhead">10.1 公开卡面</h3>
<ol class="guide-steps">
        <li>打开「个人设置 → 公开申请 → QSL/EyeBall 卡面」或「明信片卡面」。</li>
        <li>点「＋ 添加卡面」，填写公开名称。</li>
        <li>上传卡面图片；明信片还要上传卡背图片。</li>
        <li>选择卡背模板：QSL/EyeBall 使用实际打印模板；明信片用它确定宽高。</li>
        <li>保存后会出现在「库存与卡面」中，默认库存 5 张。</li>
        <li>公开页只显示有库存且模板已配置的卡面。</li>
      </ol>
      <h3 class="guide-subhead">10.2 模板字体</h3>
<ol class="guide-steps">
        <li>管理员打开「系统设置 → 全局设置 → 模板字体」。</li>
        <li>点「上传字体文件」，支持 TTF、OTF、WOFF、WOFF2，单文件不超过 8 MB。</li>
        <li>普通用户在模板编辑器的字体下拉框中选择，不能自行上传。</li>
        <li>删除字体后，使用该字体的模板会回退到系统默认字体，需要重新选择。</li>
      </ol>
      <h3 class="guide-subhead">10.3 RMKS 寄语</h3>
<ol class="guide-steps">
        <li>每个用户在「个人设置 → 卡片寄语」维护自己的寄语库；管理员在「系统设置 → 全局设置 → 卡片寄语」维护系统默认寄语。</li>
        <li>个人寄语优先于系统默认：有个人普通寄语时不再使用系统普通寄语；个人定时命中时优先于系统定时。</li>
        <li>每条寄语只包含文字。普通寄语参与随机抽取；定时寄语按「每年月日」匹配，不按年份。</li>
        <li>定时可选阳历或农历。中国节日选农历，例如八月十五中秋、五月初五端午、正月初一春节。</li>
        <li>日期范围只填月和日；跨年范围会自动环形匹配，例如腊月二十到正月十五。</li>
        <li>定时区间按卡片的生成时间判断，不是打印时间。卡片生成时间落在区间内时优先使用定时寄语。</li>
        <li>没有命中定时区间时，从普通寄语中随机抽取一条。</li>
        <li>在 QSL 模板组件库添加「RMKS 寄语」，画布上显示文字框，可调整位置、宽度和字号。</li>
        <li>打印时把选中寄语的文字填入文字框；没有寄语时该组件不输出。</li>
      </ol>
      <h3 class="guide-subhead">10.4 库存与卡面</h3>
<ol class="guide-steps">
        <li>打开「个人设置 → 库存与卡面」。页面分为「库存」和「变动记录」。</li>
        <li>库存表显示卡面、类型、当前库存、低库存阈值和操作。</li>
        <li>点「+10」或「+50」快速补货，系统立即增加库存并写入变动记录。</li>
        <li>点「调整」打开弹窗，填写变动数量、原因和备注，再点「确认调整」。</li>
        <li>低库存阈值直接在表格中修改，点「保存」生效。库存低于或等于阈值时显示低库存提示。</li>
        <li>审核通过时系统自动扣减库存，并写入「申请扣减」记录。</li>
        <li>「变动记录」显示最近 50 条，可点「删除」删除单条记录。</li>
        <li>删除记录只删除记录，不回滚库存；库存数量错误请使用「盘点校正」。</li>
      </ol>
      <div class="guide-note"><strong>库存操作含义</strong><br>
        <b>+10 / +50</b>：快速补货。<br>
        <b>补货</b>：增加库存，填写实际补印或入库数量。<br>
        <b>出库</b>：手动减少库存，用于已寄出或已使用但未经过审核扣减的卡。<br>
        <b>盘点校正</b>：按实际盘点差额增减，正数盘盈、负数盘亏。<br>
        <b>赠卡</b>：减少库存，用于赠送或交换。<br>
        <b>损耗</b>：减少库存，用于损坏、遗失或印刷报废。<br>
        <b>其他</b>：无法归入以上原因时使用，建议填写备注。<br>
        <b>申请扣减</b>：审核通过时自动扣减。<br>
        <b>删除记录</b>：只删除记录，不回滚库存。
      </div>
    </div>
  </section>
  <section class="panel guide-section" id="guide-sync">
    <div class="panel-head"><h2>11 · Wavelog、邮资、通知与一言</h2><span class="muted">同步、资费、邮件和一言</span></div>
    <div class="panel-body">
      <h3 class="guide-subhead">11.1 Wavelog 同步</h3>
<ol class="guide-steps">
        <li>在「个人设置 → Wavelog 接口」填写地址和 Token，保存后测试连接。</li>
        <li>确认寄出时，系统按设置回写 QSL sent；登记回卡时回写 QSL received。</li>
        <li>同步失败会记录错误，但不影响本站发卡和收卡数据。</li>
        <li>管理员可以在系统设置中配置全局 Wavelog，个人配置优先于全局配置。</li>
      </ol>
      <h3 class="guide-subhead">11.2 邮资</h3>
<ol class="guide-steps">
        <li>新建发卡时填写重量，系统按目的地、平信/挂号、航空/水陆路估算邮资。</li>
        <li>估算金额会自动填入实际成本，可以手动修正。</li>
        <li>管理员在全局设置 → 邮资规则中维护费率和国家映射。</li>
        <li>规则 JSON 只在明确了解结构时修改；保存后对后续估算生效。</li>
      </ol>
      <h3 class="guide-subhead">11.3 邮件通知</h3>
<ol class="guide-steps">
        <li>打开「个人设置 → 邮件通知」。</li>
        <li>填写账户邮箱和通知接收邮箱；通知邮箱留空时使用账户邮箱。</li>
        <li>默认使用服务器 SMTP。需要独立发件身份时再开启个人 SMTP。</li>
        <li>个人 SMTP 需填写主机、端口、加密方式、用户名、密码或授权码和发件地址。</li>
        <li>SMTP 密码通常不是网页登录密码，多数邮箱需要单独生成授权码。</li>
        <li>服务器 SMTP 未配置或发送失败时，不会阻断申请和审核。</li>
      </ol>
      <h3 class="guide-subhead">11.4 明信片一言</h3>
<ol class="guide-steps">
        <li>管理员在「系统设置 → 全局设置 → 注册与扩展」开启「启用明信片留言一言」。</li>
        <li>可填写句子分类，例如 <code>a,c,d,e,f,g,h,i,k</code>，留空表示全部。</li>
        <li>默认使用 <code>https://international.v1.hitokoto.cn/</code>，请求自动追加 JSON、UTF-8、最大长度和分类参数。</li>
        <li>结果缓存 5 分钟并附一言来源链接；页面加载时后台预取。</li>
        <li>接口慢或不可用时，点「换一换」最多等待 0.8 秒后使用本地备用句子。</li>
      </ol>
    </div>
  </section>
  <section class="panel guide-section" id="guide-system">
    <div class="panel-head"><h2>12 · 账户、权限、界面与 FAQ</h2><span class="muted">角色、注册、主题、移动端和排查</span></div>
    <div class="panel-body">
      <h3 class="guide-subhead">12.1 账户与权限组</h3>
<ol class="guide-steps">
        <li>管理员打开「系统设置 → 账户」新增账户，填写呼号、姓名、密码和角色。</li>
        <li>角色分为管理员、操作员和只读账户；只读账户不能提交写操作。</li>
        <li>权限组可限制打印、地址簿、模板和管理能力；集体台成员共享组内数据。</li>
        <li>管理员可查看全系统地址簿和审计，但不能直接查看其他账户的发卡、收卡、EyeBall 和打印数据。</li>
        <li>演示账号为 <code>DEMO1</code>，演示数据归属该账号，不会进入管理员或其他账户。</li>
      </ol>
      <h3 class="guide-subhead">12.2 自助注册</h3>
<ol class="guide-steps">
        <li>管理员在「系统设置 → 注册与扩展」开启或关闭自助注册。</li>
        <li>可选择邮箱验证码或管理员授权码注册。</li>
        <li>注册码有过期时间和使用次数；管理员可生成和删除。</li>
        <li>关闭注册后，已有账户仍可正常登录。</li>
      </ol>
            <h3 class="guide-subhead">12.3 设置页结构</h3>
      <ol class="guide-steps">
        <li>个人设置改为顶部横向分组标签，内容区占满页面宽度，不再使用左侧竖栏。</li>
        <li>基础：本台与回邮地址。</li>
        <li>发卡：卡片模板、打印与标签、卡片寄语、库存与卡面。</li>
        <li>对外与接口：公开申请、接口与通知；Wavelog 和邮件通知合并为内部子标签。</li>
        <li>账号：账号与安全；邀请码合并为内部子标签，只读账户不显示可写入口。</li>
        <li>卡片模板、打印与标签、账号、接口与通知都使用内部子标签，一次只展开一组，避免长页面。</li>
        <li>公开申请内部再分入口与开关、申请公告、QSL/EyeBall 卡面、明信片卡面。</li>
        <li>全局设置仍在系统设置页面内使用独立左侧导航，不属于个人设置。</li>
        <li>页面加载慢时先等待模块加载完成；不要连续刷新，避免重复请求。</li>
      </ol>
<h3 class="guide-subhead">12.4 主题与移动端</h3>
<ol class="guide-steps">
        <li>主界面右上角可切换明亮/暗色主题。</li>
        <li>公开卡片申请页默认暗色，右上角可切换；选择保存在浏览器。</li>
        <li>明信片支持横版和竖版，预览按实际毫米尺寸等比缩放，窄屏自动换行，不裁切卡面。</li>
        <li>手机端输入、表格和公开申请页自动适配窄屏；打印建议使用桌面浏览器。</li>
      </ol>
      <h3 class="guide-subhead">12.5 常见问题排查</h3>
<ol class="guide-steps">
        <li><b>打印偏移：</b>调整对应偏移，先用普通纸测试；不要使用浏览器「适合页面」。</li>
        <li><b>公开页没有卡面：</b>检查类别开关、库存是否大于 0、卡面是否绑定已配置模板。</li>
        <li><b>库存不扣减：</b>只有审核通过才自动扣减；手工寄出请在「库存与卡面」中出库。</li>
        <li><b>邮件未发送：</b>检查服务器 SMTP 或个人 SMTP；发送失败不会阻断申请。</li>
        <li><b>Wavelog 不同步：</b>检查地址、Token 和权限；失败会记录错误。</li>
        <li><b>字体不生效：</b>确认字体已上传、模板已选择并重新打印。</li>
        <li><b>库存记录误删：</b>删除记录不会回滚库存；需要修正库存请使用「盘点校正」。</li>
      </ol>
    </div>
  </section>
  `;
})();
