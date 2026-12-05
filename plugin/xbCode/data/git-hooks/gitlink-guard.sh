#!/bin/sh
# gitlink-guard
# 防止 server/plugin 下的插件目录被提交成子模块（gitlink / mode 160000）。
#
# 触发点：post-index-change（暂存后立即修正）与 pre-commit（兜底）。
#
# 做法：全程不移动、不复制、不删除任何 .git，因此插件仓库在钩子执行期间
#       始终可用，即使钩子中途被杀也不会造成仓库丢失。
#       检测到 index 中指向插件目录的 160000 条目后：
#         1. git rm -r --cached 丢掉该 gitlink；
#         2. 用插件仓库自己的 `git ls-files -c -o --exclude-standard` 取文件
#            清单（= 该仓库 git add -A 会收录的文件），已在插件仓库提交过的
#            文件保持原 mode；
#         3. 用外层仓库的忽略规则（git check-ignore）过滤一遍，避免把插件
#            仓库自己忽略、但项目根 .gitignore 不许提交的文件带进来；
#         4. hash-object（带 --path，使 .gitattributes / autocrlf 生效）
#            + update-index --index-info 逐文件写回普通 blob。
#
# 例外：.gitmodules 声明过的真实子模块；.git 为文件（gitfile）的目录。
# 安全：任何失败都以非 0 退出，宁可让 add/commit 失败，也不写入坏索引。

set -u

# 重入守卫：钩子内部会执行 git 命令，避免再次触发 post-index-change
[ -n "${XD_GITLINK_GUARD:-}" ] && exit 0

# $1=locked。索引被上层命令锁住时无法安全改写，交给 pre-commit 兜底。
[ "${1:-0}" = "1" ] && exit 0

# 快速放行：Git 执行钩子时工作目录就是仓库顶层，与本项目无关的仓库绝大多数
# 没有 server/plugin 或 plugin 目录。这里只用 shell 内建测试，不启动任何进程，
# 因此在不相关的仓库里开销接近 0（此前每仓库每次 add 要多付约 400ms）。
[ -d server/plugin ] || [ -d plugin ] || exit 0

# 一次 rev-parse 同时取出顶层目录与 git 目录，减少进程启动开销
nl='
'
gitinfo=$(git rev-parse --show-toplevel --git-dir 2>/dev/null) || exit 0
[ -n "$gitinfo" ] || exit 0
root=${gitinfo%%"$nl"*}
gitdir=${gitinfo#*"$nl"}
[ -n "$root" ] || exit 0
cd "$root" || exit 0
[ -n "$gitdir" ] || gitdir=".git"
case "$gitdir" in
    /*) ;;
    [A-Za-z]:*) ;;
    *) gitdir="$root/$gitdir" ;;
esac

log="$gitdir/gitlink-guard.log"
note() {
    printf '%s [%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$$" "$*" >> "$log" 2>/dev/null || true
}

# 由 .gitmodules 声明的真实子模块不处理
submodule_paths=""
if [ -f "$root/.gitmodules" ]; then
    submodule_paths=$(git config -f .gitmodules --get-regexp '^submodule\..*\.path$' 2>/dev/null | awk '{print $2}')
fi

# 列出 index 中指向 plugin 目录的 gitlink（每行一个路径）
list_gitlinks() {
    git ls-files -s -z -- server/plugin plugin 2>/dev/null |
        awk 'BEGIN { RS = "\0"; FS = " " } $1 == "160000" { print $4 }'
}

links=$(list_gitlinks)
[ -n "$links" ] || exit 0

export XD_GITLINK_GUARD=1

tmpdir=$(mktemp -d 2>/dev/null) || tmpdir="$gitdir/gitlink-guard.tmp"
mkdir -p "$tmpdir" 2>/dev/null
cleanup() { rm -rf "$tmpdir" 2>/dev/null || true; }
trap cleanup EXIT HUP INT TERM

failed=0
list="$tmpdir/links"
printf '%s\n' "$links" > "$list"

while IFS= read -r p; do
    [ -n "$p" ] || continue
    case "$p" in
        server/plugin/*|plugin/*) ;;
        *) continue ;;
    esac

    is_submodule=0
    for sp in $submodule_paths; do
        if [ "$sp" = "$p" ]; then
            is_submodule=1
            break
        fi
    done
    [ "$is_submodule" = "1" ] && continue

    plugdir="$root/$p"
    # 只处理「插件目录本身是独立 git 仓库（.git 为目录）」；
    # .git 为文件说明是 gitfile / worktree / 正规子模块形态，不动。
    [ -d "$plugdir/.git" ] || continue

    # 先取清单，再改索引：失败时索引仍是原来的 gitlink，不会留下半成品
    if ! git -C "$plugdir" ls-files -z -c -o --exclude-standard > "$tmpdir/files.z" 2>/dev/null; then
        echo "gitlink-guard: 无法读取 $p 的文件清单" >&2
        note "失败：ls-files $p"
        failed=1
        continue
    fi

    # 忽略过滤要用外层仓库的规则，但 gitlink 在索引里时 check-ignore 会
    # 直接报 “is in submodule”。这里复制一份索引到临时文件，只在副本里
    # 移除该 gitlink，再借副本判断，真实索引留到最后一步才动。
    cp "$gitdir/index" "$tmpdir/index" 2>/dev/null || {
        echo "gitlink-guard: 无法复制索引用于忽略判断" >&2
        note "失败：复制索引"
        failed=1
        continue
    }
    if ! GIT_INDEX_FILE="$tmpdir/index" git rm -r --cached -q -f -- "$p" >/dev/null 2>&1; then
        echo "gitlink-guard: 无法在临时索引中移除 $p" >&2
        note "失败：临时索引移除 $p"
        failed=1
        continue
    fi

    # 已跟踪文件的原 mode（保留可执行位）
    git -C "$plugdir" ls-files -s -z 2>/dev/null | tr '\0' '\n' |
        awk '{ m = $1; sub(/^[^ ]+ [0-9a-f]+ [0-9]+[ \t]/, ""); print m "\t" $0 }' > "$tmpdir/modes"

    : > "$tmpdir/indexinfo"
    bad=0
    while IFS= read -r -d '' rel; do
        # 未跟踪的嵌套目录以 dir/ 形式出现
        case "$rel" in
            */) continue ;;
        esac
        full="$plugdir/$rel"
        [ -f "$full" ] || [ -L "$full" ] || continue

        # 用外层仓库的忽略规则过滤（在剔除了该 gitlink 的临时索引上判断）
        if GIT_INDEX_FILE="$tmpdir/index" git check-ignore -q -- "$p/$rel" 2>/dev/null; then
            continue
        fi

        if [ -L "$full" ]; then
            if ! sha=$(readlink -- "$full" | git hash-object -w --stdin 2>/dev/null); then
                echo "gitlink-guard: 无法计算符号链接 $p/$rel" >&2
                note "失败：hash-object 链接 $p/$rel"
                bad=1
                break
            fi
            printf '120000 %s\t%s\n' "$sha" "$p/$rel" >> "$tmpdir/indexinfo"
            continue
        fi

        mode=100644
        m=$(awk -F'\t' -v k="$rel" '$2 == k { print $1; exit }' "$tmpdir/modes" 2>/dev/null)
        if [ -n "$m" ]; then
            mode=$m
        elif [ -x "$full" ]; then
            mode=100755
        fi

        # --path 用相对仓库根的完整路径，使外层 .gitattributes / autocrlf 生效
        if ! sha=$(git hash-object -w --path="$p/$rel" -- "$full" 2>/dev/null); then
            echo "gitlink-guard: 无法计算 $p/$rel 的 blob" >&2
            note "失败：hash-object $p/$rel"
            bad=1
            break
        fi
        printf '%s %s\t%s\n' "$mode" "$sha" "$p/$rel" >> "$tmpdir/indexinfo"
    done < "$tmpdir/files.z"

    if [ "$bad" = "1" ]; then
        failed=1
        continue
    fi

    if ! git rm -r --cached -q -f -- "$p" >/dev/null 2>&1; then
        echo "gitlink-guard: 无法从索引移除子模块条目 $p" >&2
        note "失败：git rm --cached $p"
        failed=1
        continue
    fi

    if [ -s "$tmpdir/indexinfo" ]; then
        if ! git update-index --add --index-info < "$tmpdir/indexinfo" >/dev/null 2>&1; then
            echo "gitlink-guard: 无法写回 $p 的文件索引" >&2
            note "失败：update-index $p"
            failed=1
            continue
        fi
    fi

    note "已把 $p 的 gitlink 改写为普通文件（$(wc -l < "$tmpdir/indexinfo" | tr -d ' ') 个文件）"
done < "$list"

remaining=$(list_gitlinks)
if [ -n "$remaining" ]; then
    echo "gitlink-guard: 仍存在指向插件目录的子模块条目：" >&2
    echo "$remaining" >&2
    note "失败：仍残留 gitlink [$remaining]"
    exit 1
fi

[ "$failed" = "1" ] && exit 1
exit 0
