# ブロックチェーン入金確認に使う外部サービス（比較と提案）

調査日: 2026-12-06。価格は各社の料金ページと比較サイトの記載です。契約前に公式ページで再確認してください。円換算は 1ドル=150円で計算しています。

## このシステムで必要なこと

- 決済ごとに、加盟店ウォレットへの着金を検知する。BTC / ETH / SOL / XRP / JPYC（ERC-20）。
- 承認数（コンファメーション）を追跡する。BTC は最大6、ETH・JPYC は最大12。
- お客様が画面の前で待っている間は5秒ごとに確認し、それ以外は毎分確認する（設計済み）。

## 1か月あたりの呼び出し数の目安（試算）

- 1決済あたり約150回: 待機中の確認が最大10分で約120回、承認待ちの追跡が約30回。
- 月1,000決済で約15万回、月10,000決済で約150万回。

## 候補

| サービス | 対応チェーン | 無料枠 | 有料 | 注意点 |
|---|---|---|---|---|
| mempool.space 公開API | BTC | 無料 | 法人向け $1,499/月〜 | 公開APIは上限が非公開で、超えると拒否・遮断あり。保証なし |
| Alchemy | ETH・JPYC（Solana も可） | 3,000万CU/月 | 従量 約$0.45〜0.52 / 100万CU | 呼び出しの種類で消費CUが違う（約10〜150CU） |
| Etherscan API | ETH・JPYC | 1日10万回・毎秒3回 | 超過 $3 / 10万回 | 無料はチェーン限定 |
| Helius | SOL | 100万クレジット/月・毎秒10回 | Developer $49/月（1,000万） | Solana 専門 |
| XRPL 公開サーバー | XRP | 無料 | — | 保証なし。本番は複数サーバーを切り替えて使う |
| QuickNode | 多数（BTC・ETH・SOL など） | 1か月の試用（1,000万クレジット） | Build $49/月（8,000万）、年払い $34/月 | 1回 約20クレジット。XRP・BTC の提供プランは要確認 |

## 提案

1. **開発・検証中（今）: 0円**
   - BTC は mempool.space 公開API、ETH・JPYC は Alchemy 無料枠、SOL は Helius 無料枠、XRP は XRPL 公開サーバー。
   - 試算上、月1,000決済程度までは無料枠に収まります。
2. **本番開始時: 月 約0〜7,500円**
   - 上の構成をそのまま使い、加えて「1社が止まったら別の会社に切り替える」予備を持ちます。
   - 例: ETH は Alchemy → Etherscan。
   - 有料化が必要になるのは、BTC 公開APIの制限に当たったときか、取引量が増えたときです。
   - その場合の最初の候補は QuickNode Build（$49/月 ≒ 7,350円）です。
3. 入金監視は「接続先を設定で切り替えられる」作りにします。業者の変更はコード修正なしで行えます。

## 出典

- QuickNode 料金: https://quicknode.com/pricing ／ https://costbench.com/software/blockchain-nodes/quicknode/
- Alchemy 料金: https://triport.io/rpc/alchemy ／ https://markaicode.com/pricing/alchemy-pricing/
- Helius 料金: https://docs.rpcplane.dev/providers/helius/ ／ https://chainstack.com/learn/compare/free-solana-rpc/
- mempool.space Enterprise: https://mempool.space/enterprise
- Etherscan 制限: https://docs.etherscan.io/resources/rate-limits
